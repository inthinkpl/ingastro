<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Models\SuperAdminAuditLog;
use App\Models\Tenant;
use App\Services\TenantCloneService;
use App\Services\TenantIndustryTemplateService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CentralTenantTemplateController extends Controller
{
    public function applyTemplate(Request $request)
    {
        $allowedTemplates = array_keys(TenantIndustryTemplateService::definitions());

        $validated = $request->validate([
            'tenant_id'     => ['required', 'string'],
            'template_key'  => ['required', 'string', Rule::in($allowedTemplates)],
            'wipe_existing' => ['sometimes', 'boolean'],
        ]);

        $tenant = Tenant::on('mysql')->findOrFail($validated['tenant_id']);
        $wipe   = (bool) ($validated['wipe_existing'] ?? false);

        try {
            $stats = TenantIndustryTemplateService::applyToTenant($tenant, $validated['template_key'], $wipe);
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', 'Błąd wgrywania szablonu: ' . $e->getMessage());
        }

        SuperAdminAuditLog::record(
            'tenant.template_applied',
            "Wgrano szablon '{$validated['template_key']}' do lokalu {$tenant->id}",
            'tenant',
            (string) $tenant->id,
            array_merge($stats, ['template' => $validated['template_key'], 'wipe_existing' => $wipe])
        );

        return redirect()->back()->with(
            'success',
            "Szablon '{$validated['template_key']}' wgrany do {$tenant->id} (kategorie: {$stats['categories']}, pozycje: {$stats['products']}, dodatki: {$stats['modifiers']})."
        );
    }

    public function cloneTenant(Request $request)
    {
        $validated = $request->validate([
            'source_tenant_id' => ['required', 'string', 'different:target_tenant_id'],
            'target_tenant_id' => ['required', 'string'],
            'include_config'   => ['sometimes', 'boolean'],
            'wipe_target'      => ['sometimes', 'boolean'],
        ]);

        $source = Tenant::on('mysql')->findOrFail($validated['source_tenant_id']);
        $target = Tenant::on('mysql')->findOrFail($validated['target_tenant_id']);

        try {
            $stats = TenantCloneService::cloneMenuAndConfig(
                $source,
                $target,
                (bool) ($validated['include_config'] ?? true),
                (bool) ($validated['wipe_target'] ?? false)
            );
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', 'Błąd klonowania lokalu: ' . $e->getMessage());
        }

        SuperAdminAuditLog::record(
            'tenant.cloned',
            "Sklonowano menu/konfigurację z {$source->id} do {$target->id}",
            'tenant',
            (string) $target->id,
            array_merge($stats, ['source_tenant_id' => $source->id])
        );

        return redirect()->back()->with(
            'success',
            "Sklonowano z {$source->id} do {$target->id} (kategorie: {$stats['categories']}, produkty: {$stats['products']}, wpisy konfiguracji: {$stats['config_rows']})."
        );
    }
}