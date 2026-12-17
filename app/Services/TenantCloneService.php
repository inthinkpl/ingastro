<?php

namespace App\Services;

use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class TenantCloneService
{
    /**
     * Bezpieczna lista tabel konfiguracyjnych i menu (z zachowaniem relacji).
     * Tabele transakcyjne (orders, customers, invoices, payments, fiscal_logs) są celowo pominięte.
     */
    private const CLONABLE_CONFIG_TABLES = [
        'settings',
        'restaurant_settings',
        'modifiers',
        'addons',
        'extras',
        'delivery_zones',
        'tables',
    ];

    public static function cloneMenuAndConfig(
        Tenant $source,
        Tenant $target,
        bool $includeConfigTables = true,
        bool $wipeTargetFirst = false
    ): array {
        if ($source->id === $target->id) {
            throw new \InvalidArgumentException('Lokal źródłowy i docelowy nie mogą być takie same.');
        }

        $snapshot = [
            'categories' => [],
            'products'   => [],
            'tables'     => [],
        ];

        // 1. Odczyt z bazy źródłowej
        $source->run(function () use ($includeConfigTables, &$snapshot) {
            if (Schema::hasTable('categories')) {
                $snapshot['categories'] = DB::table('categories')
                    ->get()
                    ->map(fn ($row) => (array) $row)
                    ->all();
            }

            if (Schema::hasTable('products')) {
                $snapshot['products'] = DB::table('products')
                    ->get()
                    ->map(fn ($row) => (array) $row)
                    ->all();
            }

            if ($includeConfigTables) {
                foreach (self::CLONABLE_CONFIG_TABLES as $table) {
                    if (Schema::hasTable($table)) {
                        $snapshot['tables'][$table] = DB::table($table)
                            ->get()
                            ->map(fn ($row) => (array) $row)
                            ->all();
                    }
                }
            }
        });

        $stats = [
            'categories' => 0,
            'products'   => 0,
            'config_rows' => 0,
        ];

        // 2. Zapis do bazy docelowej z przemapowaniem ID kategorii
        $target->run(function () use ($snapshot, $wipeTargetFirst, &$stats) {
            DB::statement('SET FOREIGN_KEY_CHECKS=0');

            try {
                if ($wipeTargetFirst) {
                    if (Schema::hasTable('products')) {
                        DB::table('products')->truncate();
                    }
                    if (Schema::hasTable('categories')) {
                        DB::table('categories')->truncate();
                    }
                    foreach (array_keys($snapshot['tables']) as $table) {
                        if (Schema::hasTable($table)) {
                            DB::table($table)->truncate();
                        }
                    }
                }

                $categoryIdMap = [];
                if (Schema::hasTable('categories') && ! empty($snapshot['categories'])) {
                    $targetCatCols = array_flip(Schema::getColumnListing('categories'));
                    foreach ($snapshot['categories'] as $row) {
                        $oldId = $row['id'] ?? null;
                        unset($row['id']);
                        $filtered = array_intersect_key($row, $targetCatCols);
                        $newId = DB::table('categories')->insertGetId($filtered);
                        if ($oldId !== null) {
                            $categoryIdMap[$oldId] = $newId;
                        }
                        $stats['categories']++;
                    }
                }

                if (Schema::hasTable('products') && ! empty($snapshot['products'])) {
                    $targetProdCols = array_flip(Schema::getColumnListing('products'));
                    foreach ($snapshot['products'] as $row) {
                        unset($row['id']);
                        if (isset($row['category_id'], $categoryIdMap[$row['category_id']])) {
                            $row['category_id'] = $categoryIdMap[$row['category_id']];
                        }
                        $filtered = array_intersect_key($row, $targetProdCols);
                        DB::table('products')->insert($filtered);
                        $stats['products']++;
                    }
                }

                foreach ($snapshot['tables'] as $table => $rows) {
                    if (empty($rows) || ! Schema::hasTable($table)) {
                        continue;
                    }
                    $targetCols = array_flip(Schema::getColumnListing($table));
                    foreach ($rows as $row) {
                        unset($row['id']);
                        $filtered = array_intersect_key($row, $targetCols);
                        if (! empty($filtered)) {
                            DB::table($table)->insert($filtered);
                            $stats['config_rows']++;
                        }
                    }
                }
            } finally {
                DB::statement('SET FOREIGN_KEY_CHECKS=1');
            }
        });

        return $stats;
    }
}