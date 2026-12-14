<?php

namespace App\Services;

use App\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

class TenantDatabaseBackupService
{
    /**
     * Katalog przechowujący kopie zapasowe SQL baz tenantów (poza publicznym webrootem)
     */
    public static function getBackupDirectory(): string
    {
        $dir = storage_path('app/private/tenant-backups');
        if (!File::exists($dir)) {
            File::makeDirectory($dir, 0755, true, true);
        }

        return $dir;
    }

    /**
     * Zwraca mapę [nazwa_bazy => rozmiar_w_MB] z information_schema dla wskazanych baz danych
     */
    public static function getDatabasesSizeMap(array $dbNames): array
    {
        $filtered = array_values(array_filter(array_unique($dbNames)));
        if (empty($filtered)) {
            return [];
        }

        try {
            $rows = DB::connection('mysql')
                ->table('information_schema.TABLES')
                ->selectRaw('TABLE_SCHEMA as db_name, ROUND(SUM(DATA_LENGTH + INDEX_LENGTH) / 1024 / 1024, 2) as size_mb')
                ->whereIn('TABLE_SCHEMA', $filtered)
                ->groupBy('TABLE_SCHEMA')
                ->get();

            $map = [];
            foreach ($rows as $row) {
                $map[(string) $row->db_name] = (float) ($row->size_mb ?? 0);
            }

            return $map;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Sprawdza, czy nazwa pliku odpowiada prawidłowemu plikowi kopii (.sql.gz lub .sql)
     */
    private static function isBackupFilename(string $filename): bool
    {
        return (bool) preg_match('/^[a-zA-Z0-9._-]+\.sql(\.gz)?$/', $filename);
    }

    /**
     * Wyodrębnia identyfikator tenanta z nazwy pliku backupu (obsługuje też pliki z dopiskiem _upload)
     */
    public static function extractTenantIdFromFilename(string $filename): ?string
    {
        $safeName = basename($filename);
        if (preg_match('/^backup_([a-zA-Z0-9_-]+)_\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}(?:_[a-zA-Z0-9-]+)?\.sql(\.gz)?$/', $safeName, $matches)) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Zwraca listę wszystkich zapisanych kopii zapasowych (.sql.gz oraz .sql) posortowaną od najnowszej
     */
    public static function listBackups(): array
    {
        $dir = self::getBackupDirectory();
        if (!File::exists($dir)) {
            return [];
        }

        $files = File::files($dir);
        $backups = [];

        foreach ($files as $file) {
            $filename = $file->getFilename();
            if (!self::isBackupFilename($filename)) {
                continue;
            }

            $tenantId = self::extractTenantIdFromFilename($filename) ?? 'unknown';
            $sizeBytes = $file->getSize();

            $backups[] = [
                'filename'      => $filename,
                'tenant_id'     => $tenantId,
                'is_compressed' => str_ends_with($filename, '.gz'),
                'is_uploaded'   => (bool) preg_match('/_upload\.sql(\.gz)?$/', $filename),
                'size_bytes'    => $sizeBytes,
                'size_mb'       => round($sizeBytes / 1024 / 1024, 2),
                'created_at'    => Carbon::createFromTimestamp($file->getMTime())->format('Y-m-d H:i:s'),
                'timestamp'     => $file->getMTime(),
            ];
        }

        usort($backups, fn ($a, $b) => $b['timestamp'] <=> $a['timestamp']);

        return $backups;
    }

    /**
     * Waliduje i zapisuje w repozytorium ręcznie wgrany plik kopii (.sql.gz lub .sql) dla wybranego lokalu
     */
    public static function storeUploadedBackup(Tenant $tenant, UploadedFile $file): array
    {
        if (!$file->isValid()) {
            throw new \RuntimeException('Przesyłanie pliku nie powiodło się. Sprawdź limity upload_max_filesize / post_max_size na serwerze.');
        }

        $originalName = strtolower((string) $file->getClientOriginalName());
        $isGzip = str_ends_with($originalName, '.sql.gz');
        $isSql = !$isGzip && str_ends_with($originalName, '.sql');

        if (!$isGzip && !$isSql) {
            throw new \RuntimeException('Nieprawidłowe rozszerzenie pliku. Dozwolone są wyłącznie pliki .sql.gz oraz .sql.');
        }

        $realPath = $file->getRealPath();
        if (!$realPath || !File::exists($realPath) || File::size($realPath) === 0) {
            throw new \RuntimeException('Przesłany plik kopii zapasowej jest pusty lub nieczytelny.');
        }

        self::validateUploadedSqlPayload($realPath, $isGzip);

        $tenantId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $tenant->id);
        $timestamp = now()->format('Y-m-d_H-i-s');
        $extension = $isGzip ? 'sql.gz' : 'sql';
        $targetDir = self::getBackupDirectory();

        $filename = "backup_{$tenantId}_{$timestamp}_upload.{$extension}";
        $counter = 1;
        while (File::exists($targetDir . DIRECTORY_SEPARATOR . $filename)) {
            $filename = "backup_{$tenantId}_{$timestamp}_upload-{$counter}.{$extension}";
            $counter++;
        }

        $file->move($targetDir, $filename);
        $fullPath = $targetDir . DIRECTORY_SEPARATOR . $filename;
        $sizeBytes = File::size($fullPath);

        return [
            'filename'      => $filename,
            'path'          => $fullPath,
            'tenant_id'     => $tenantId,
            'is_compressed' => $isGzip,
            'size_bytes'    => $sizeBytes,
            'size_mb'       => round($sizeBytes / 1024 / 1024, 2),
        ];
    }

    /**
     * Weryfikuje strukturę nagłówka GZIP oraz początkową zawartość SQL wgrywanego pliku
     */
    private static function validateUploadedSqlPayload(string $path, bool $isGzip): void
    {
        if ($isGzip) {
            $rawHandle = fopen($path, 'rb');
            if ($rawHandle === false) {
                throw new \RuntimeException('Nie można otworzyć przesłanego archiwum GZIP.');
            }
            $magic = fread($rawHandle, 2);
            fclose($rawHandle);

            if ($magic !== "\x1f\x8b") {
                throw new \RuntimeException('Plik ma rozszerzenie .sql.gz, ale nie jest prawidłowym archiwum GZIP.');
            }

            if (!function_exists('gzopen')) {
                throw new \RuntimeException('Rozszerzenie PHP zlib (gzopen) nie jest dostępne na serwerze.');
            }

            $gz = gzopen($path, 'rb');
            if ($gz === false) {
                throw new \RuntimeException('Nie można rozpakować przesłanego archiwum .sql.gz.');
            }
            $sample = (string) gzread($gz, 16384);
            gzclose($gz);
        } else {
            $handle = fopen($path, 'rb');
            if ($handle === false) {
                throw new \RuntimeException('Nie można otworzyć przesłanego pliku .sql.');
            }
            $sample = (string) fread($handle, 16384);
            fclose($handle);
        }

        // Usunięcie opcjonalnego UTF-8 BOM
        $sample = preg_replace('/^\xEF\xBB\xBF/', '', $sample) ?? $sample;

        if (trim($sample) === '' || str_contains($sample, "\0")) {
            throw new \RuntimeException('Plik nie zawiera prawidłowego tekstu zrzutu SQL.');
        }

        if (preg_match('/<\?(php|=)/i', $sample)) {
            throw new \RuntimeException('Plik zawiera niedozwolone znaczniki skryptowe i został odrzucony.');
        }

        $hasSqlSignature = (bool) preg_match(
            '/\b(CREATE\s+TABLE|INSERT\s+INTO|DROP\s+TABLE|ALTER\s+TABLE|SET\s+NAMES|SET\s+FOREIGN_KEY_CHECKS|USE\s+`?)\b|^--|^\/\*!/im',
            $sample
        );

        if (!$hasSqlSignature) {
            throw new \RuntimeException('Zawartość pliku nie przypomina prawidłowego zrzutu bazy danych MySQL/MariaDB.');
        }
    }

    /**
     * Usuwa pliki kopii zapasowych (.sql.gz oraz .sql) starsze niż podana liczba dni
     */
    public static function pruneOldBackups(int $retentionDays = 14): array
    {
        $dir = self::getBackupDirectory();
        if (!File::exists($dir)) {
            return ['deleted_count' => 0, 'freed_mb' => 0.0, 'deleted_files' => []];
        }

        $cutoffTimestamp = now()->subDays(max(1, $retentionDays))->getTimestamp();
        $deletedFiles = [];
        $freedBytes = 0;

        foreach (File::files($dir) as $file) {
            $name = $file->getFilename();
            if (!self::isBackupFilename($name)) {
                continue;
            }

            if ($file->getMTime() < $cutoffTimestamp) {
                $size = $file->getSize();

                if (File::delete($file->getPathname())) {
                    $deletedFiles[] = $name;
                    $freedBytes += $size;
                }
            }
        }

        return [
            'deleted_count' => count($deletedFiles),
            'freed_mb'      => round($freedBytes / 1024 / 1024, 2),
            'deleted_files' => $deletedFiles,
        ];
    }

    /**
     * Zwraca bezpieczną pełną ścieżkę do pliku kopii (ochrona przed Path Traversal)
     */
    public static function resolveBackupPath(string $filename): ?string
    {
        $safeName = basename($filename);
        if (!self::isBackupFilename($safeName)) {
            return null;
        }

        $fullPath = self::getBackupDirectory() . DIRECTORY_SEPARATOR . $safeName;

        return File::exists($fullPath) ? $fullPath : null;
    }

    /**
     * Tworzy skompresowaną w locie kopię zapasową .sql.gz bazy wybranego lokalu
     */
    public static function createBackupForTenant(Tenant $tenant): array
    {
        $tenantId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $tenant->id);
        $dbName = $tenant->tenancy_db_name ?: ('tenant_' . $tenantId);
        $timestamp = now()->format('Y-m-d_H-i-s');
        $useGzip = function_exists('gzopen');
        $extension = $useGzip ? 'sql.gz' : 'sql';

        $filename = "backup_{$tenantId}_{$timestamp}.{$extension}";
        $fullPath = self::getBackupDirectory() . DIRECTORY_SEPARATOR . $filename;

        $methodUsed = $useGzip ? 'mysqldump+gzip' : 'mysqldump';

        if (!self::dumpViaMysqldump($dbName, $fullPath, $useGzip)) {
            $methodUsed = $useGzip ? 'php-pdo+gzip' : 'php-pdo';
            self::dumpViaPhp($tenant, $dbName, $fullPath, $useGzip);
        }

        if (!File::exists($fullPath) || File::size($fullPath) === 0) {
            throw new \RuntimeException("Nie udało się wygenerować niepustego pliku kopii zapasowej dla bazy {$dbName}.");
        }

        $sizeBytes = File::size($fullPath);

        return [
            'filename'   => $filename,
            'path'       => $fullPath,
            'db_name'    => $dbName,
            'method'     => $methodUsed,
            'size_bytes' => $sizeBytes,
            'size_mb'    => round($sizeBytes / 1024 / 1024, 2),
        ];
    }

    /**
     * Bezpiecznie odtwarza bazę danych wybranego lokalu z pliku .sql.gz lub .sql
     * Przed nadpisaniem danych automatycznie wykonuje bieżącą kopię bezpieczeństwa.
     */
    public static function restoreBackupForTenant(Tenant $tenant, string $filename): array
    {
        $backupPath = self::resolveBackupPath($filename);
        if (!$backupPath) {
            throw new \RuntimeException('Wybrany plik kopii zapasowej nie istnieje lub ma nieprawidłową nazwę.');
        }

        $safeFilename = basename($backupPath);
        $fileTenantId = self::extractTenantIdFromFilename($safeFilename);

        if ($fileTenantId === null || $fileTenantId !== (string) $tenant->id) {
            throw new \RuntimeException("Plik {$safeFilename} nie należy do lokalu {$tenant->id} — operacja została zablokowana ze względów bezpieczeństwa.");
        }

        $isGzip = str_ends_with($safeFilename, '.gz');
        if ($isGzip && !function_exists('gzopen')) {
            throw new \RuntimeException('Rozszerzenie PHP zlib (gzopen) nie jest dostępne na serwerze do odczytu plików .sql.gz.');
        }

        $dbName = $tenant->tenancy_db_name ?: ('tenant_' . $tenant->id);

        // Krok 1: Automatyczny backup bezpieczeństwa aktualnego stanu bazy przed nadpisaniem
        $preRestoreBackup = self::createBackupForTenant($tenant);

        // Krok 2: Odtworzenie bazy (natywny klient mysql lub niezależny parser PHP/PDO)
        $methodUsed = 'mysql-cli';
        if (!self::restoreViaMysqlCli($dbName, $backupPath, $isGzip)) {
            $methodUsed = 'php-pdo';
            self::restoreViaPhp($tenant, $backupPath, $isGzip);
        }

        return [
            'restored_file'       => $safeFilename,
            'db_name'             => $dbName,
            'method'              => $methodUsed,
            'pre_restore_backup'  => $preRestoreBackup['filename'],
            'pre_restore_size_mb' => $preRestoreBackup['size_mb'],
        ];
    }

    /**
     * Próba odtworzenia zrzutu przez natywny klient CLI mysql ze strumieniem danych (bez shella)
     */
    private static function restoreViaMysqlCli(string $dbName, string $backupPath, bool $isGzip): bool
    {
        try {
            if (!class_exists(Process::class)) {
                return false;
            }

            $cfg = config('database.connections.mysql');
            $host = $cfg['host'] ?? '127.0.0.1';
            $port = (string) ($cfg['port'] ?? '3306');
            $user = $cfg['username'] ?? 'root';
            $pass = (string) ($cfg['password'] ?? '');

            $args = [
                'mysql',
                "--host={$host}",
                "--port={$port}",
                "--user={$user}",
                '--default-character-set=utf8mb4',
                $dbName,
            ];

            $env = $pass !== '' ? ['MYSQL_PWD' => $pass] : [];

            $inputStream = (function () use ($backupPath, $isGzip) {
                $handle = $isGzip ? gzopen($backupPath, 'rb') : fopen($backupPath, 'rb');
                if ($handle === false) {
                    throw new \RuntimeException("Nie można otworzyć pliku kopii {$backupPath}.");
                }

                try {
                    while (!($isGzip ? gzeof($handle) : feof($handle))) {
                        $chunk = $isGzip ? gzread($handle, 65536) : fread($handle, 65536);
                        if ($chunk !== false && $chunk !== '') {
                            yield $chunk;
                        }
                    }
                } finally {
                    if ($isGzip) {
                        gzclose($handle);
                    } else {
                        fclose($handle);
                    }
                }
            })();

            $process = new Process($args, null, $env, $inputStream);
            $process->setTimeout(180);
            $process->run();

            return $process->isSuccessful();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Strumieniowe odtwarzanie zrzutu .sql / .sql.gz w czystym PHP/PDO (działa na każdym hostingu)
     */
    private static function restoreViaPhp(Tenant $tenant, string $backupPath, bool $isGzip): void
    {
        $tenant->run(function () use ($backupPath, $isGzip) {
            $pdo = DB::connection()->getPdo();
            $handle = $isGzip ? gzopen($backupPath, 'rb') : fopen($backupPath, 'rb');

            if ($handle === false) {
                throw new \RuntimeException("Nie można otworzyć pliku kopii {$backupPath} do odczytu.");
            }

            $pdo->exec('SET NAMES utf8mb4');
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

            $buffer = '';
            $inSingleQuote = false;
            $inDoubleQuote = false;
            $inBacktick = false;
            $inBlockComment = false;

            try {
                while (!($isGzip ? gzeof($handle) : feof($handle))) {
                    $line = $isGzip ? gzgets($handle, 65536) : fgets($handle, 65536);
                    if ($line === false) {
                        break;
                    }

                    $trimmed = ltrim($line);
                    if (!$inSingleQuote && !$inDoubleQuote && !$inBacktick && !$inBlockComment) {
                        if ($trimmed === '' || str_starts_with($trimmed, '--') || str_starts_with($trimmed, '#')) {
                            continue;
                        }
                    }

                    $len = strlen($line);
                    for ($i = 0; $i < $len; $i++) {
                        $ch = $line[$i];
                        $next = ($i + 1 < $len) ? $line[$i + 1] : '';

                        if ($inBlockComment) {
                            if ($ch === '*' && $next === '/') {
                                $inBlockComment = false;
                                $i++;
                            }
                            continue;
                        }

                        if (!$inSingleQuote && !$inDoubleQuote && !$inBacktick) {
                            if ($ch === '/' && $next === '*') {
                                $third = ($i + 2 < $len) ? $line[$i + 2] : '';
                                if ($third !== '!') {
                                    $inBlockComment = true;
                                    $i++;
                                    continue;
                                }
                            }
                            if ($ch === '-' && $next === '-' && ($i + 2 >= $len || ctype_space($line[$i + 2]))) {
                                break;
                            }
                        }

                        if ($ch === '\\' && ($inSingleQuote || $inDoubleQuote)) {
                            $buffer .= $ch;
                            if ($i + 1 < $len) {
                                $buffer .= $line[$i + 1];
                                $i++;
                            }
                            continue;
                        }

                        if ($ch === "'" && !$inDoubleQuote && !$inBacktick) {
                            if ($inSingleQuote && $next === "'") {
                                $buffer .= "''";
                                $i++;
                                continue;
                            }
                            $inSingleQuote = !$inSingleQuote;
                        } elseif ($ch === '"' && !$inSingleQuote && !$inBacktick) {
                            if ($inDoubleQuote && $next === '"') {
                                $buffer .= '""';
                                $i++;
                                continue;
                            }
                            $inDoubleQuote = !$inDoubleQuote;
                        } elseif ($ch === '`' && !$inSingleQuote && !$inDoubleQuote) {
                            $inBacktick = !$inBacktick;
                        }

                        if ($ch === ';' && !$inSingleQuote && !$inDoubleQuote && !$inBacktick) {
                            $statement = trim($buffer);
                            if ($statement !== '') {
                                $pdo->exec($statement);
                            }
                            $buffer = '';
                            continue;
                        }

                        $buffer .= $ch;
                    }
                }

                $remaining = trim($buffer);
                if ($remaining !== '') {
                    $pdo->exec($remaining);
                }
            } finally {
                try {
                    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
                } catch (\Throwable $e) {
                }

                if ($isGzip) {
                    gzclose($handle);
                } else {
                    fclose($handle);
                }
            }
        });
    }

    /**
     * Próba wykonania zrzutu za pomocą natywnego narzędzia mysqldump z kompresją strumieniową GZIP
     */
    private static function dumpViaMysqldump(string $dbName, string $outputPath, bool $useGzip): bool
    {
        $tempSqlPath = $useGzip ? ($outputPath . '.tmp.sql') : $outputPath;

        try {
            if (!class_exists(Process::class)) {
                return false;
            }

            $cfg = config('database.connections.mysql');
            $host = $cfg['host'] ?? '127.0.0.1';
            $port = (string) ($cfg['port'] ?? '3306');
            $user = $cfg['username'] ?? 'root';
            $pass = (string) ($cfg['password'] ?? '');

            $args = [
                'mysqldump',
                "--host={$host}",
                "--port={$port}",
                "--user={$user}",
                '--single-transaction',
                '--quick',
                '--routines',
                '--triggers',
                '--default-character-set=utf8mb4',
                "--result-file={$tempSqlPath}",
                $dbName,
            ];

            $env = $pass !== '' ? ['MYSQL_PWD' => $pass] : [];

            $process = new Process($args, null, $env);
            $process->setTimeout(120);
            $process->run();

            if (!$process->isSuccessful() || !File::exists($tempSqlPath) || File::size($tempSqlPath) <= 100) {
                if (File::exists($tempSqlPath)) {
                    File::delete($tempSqlPath);
                }
                return false;
            }

            if ($useGzip) {
                self::compressFileToGzip($tempSqlPath, $outputPath);
                File::delete($tempSqlPath);
            }

            return File::exists($outputPath) && File::size($outputPath) > 20;
        } catch (\Throwable $e) {
            if (File::exists($tempSqlPath)) {
                File::delete($tempSqlPath);
            }
            if ($useGzip && File::exists($outputPath)) {
                File::delete($outputPath);
            }
            return false;
        }
    }

    /**
     * Strumieniowa kompresja pliku tymczasowego .sql do archiwum .sql.gz w blokach 64 KB
     */
    private static function compressFileToGzip(string $sourcePath, string $destGzipPath): void
    {
        $in = fopen($sourcePath, 'rb');
        if ($in === false) {
            throw new \RuntimeException("Nie można otworzyć pliku źródłowego {$sourcePath} do kompresji.");
        }

        $out = gzopen($destGzipPath, 'wb6');
        if ($out === false) {
            fclose($in);
            throw new \RuntimeException("Nie można utworzyć archiwum GZIP {$destGzipPath}.");
        }

        try {
            while (!feof($in)) {
                $chunk = fread($in, 65536);
                if ($chunk !== false && $chunk !== '') {
                    gzwrite($out, $chunk);
                }
            }
        } finally {
            fclose($in);
            gzclose($out);
        }
    }

    /**
     * Niezależny od powłoki generator zrzutu SQL w czystym PHP ze strumieniową kompresją GZIP w locie
     */
    private static function dumpViaPhp(Tenant $tenant, string $dbName, string $outputPath, bool $useGzip): void
    {
        $tenant->run(function () use ($tenant, $dbName, $outputPath, $useGzip) {
            $pdo = DB::connection()->getPdo();
            $handle = $useGzip ? gzopen($outputPath, 'wb6') : fopen($outputPath, 'wb');

            if ($handle === false) {
                throw new \RuntimeException("Nie można otworzyć pliku {$outputPath} do zapisu.");
            }

            $write = static function (string $data) use ($handle, $useGzip): void {
                if ($useGzip) {
                    gzwrite($handle, $data);
                } else {
                    fwrite($handle, $data);
                }
            };

            try {
                $write("-- InGastro SaaS SQL Backup\n");
                $write("-- Tenant: {$tenant->id}\n");
                $write("-- Database: {$dbName}\n");
                $write("-- Generated at: " . now()->toDateTimeString() . "\n\n");
                $write("SET NAMES utf8mb4;\n");
                $write("SET FOREIGN_KEY_CHECKS = 0;\n\n");

                $tablesStmt = $pdo->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"');
                $tables = $tablesStmt ? $tablesStmt->fetchAll(\PDO::FETCH_COLUMN, 0) : [];

                foreach ($tables as $table) {
                    $quotedTable = '`' . str_replace('`', '``', $table) . '`';

                    $write("-- --------------------------------------------------------\n");
                    $write("-- Struktura tabeli {$quotedTable}\n");
                    $write("-- --------------------------------------------------------\n\n");
                    $write("DROP TABLE IF EXISTS {$quotedTable};\n");

                    $createStmt = $pdo->query("SHOW CREATE TABLE {$quotedTable}");
                    $createRow = $createStmt ? $createStmt->fetch(\PDO::FETCH_NUM) : null;
                    if ($createRow && isset($createRow[1])) {
                        $write($createRow[1] . ";\n\n");
                    }

                    $dataStmt = $pdo->query("SELECT * FROM {$quotedTable}");
                    if (!$dataStmt) {
                        continue;
                    }

                    $batch = [];
                    $columnsSql = null;

                    while ($row = $dataStmt->fetch(\PDO::FETCH_ASSOC)) {
                        if ($columnsSql === null) {
                            $cols = array_map(fn ($c) => '`' . str_replace('`', '``', $c) . '`', array_keys($row));
                            $columnsSql = implode(', ', $cols);
                        }

                        $values = [];
                        foreach ($row as $val) {
                            if ($val === null) {
                                $values[] = 'NULL';
                            } elseif (is_bool($val)) {
                                $values[] = $val ? '1' : '0';
                            } elseif (is_int($val) || is_float($val)) {
                                $values[] = (string) $val;
                            } else {
                                $values[] = $pdo->quote((string) $val);
                            }
                        }

                        $batch[] = '(' . implode(', ', $values) . ')';

                        if (count($batch) >= 200) {
                            $write("INSERT INTO {$quotedTable} ({$columnsSql}) VALUES\n" . implode(",\n", $batch) . ";\n");
                            $batch = [];
                        }
                    }

                    if (!empty($batch) && $columnsSql !== null) {
                        $write("INSERT INTO {$quotedTable} ({$columnsSql}) VALUES\n" . implode(",\n", $batch) . ";\n");
                    }

                    $write("\n");
                }

                $write("SET FOREIGN_KEY_CHECKS = 1;\n");
            } finally {
                if ($useGzip) {
                    gzclose($handle);
                } else {
                    fclose($handle);
                }
            }
        });
    }
}