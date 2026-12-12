<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SuperAdminAuditLog extends Model
{
    /**
     * Połączenie centralne przechowujące logi Super Admin HQ
     */
    protected $connection = 'mysql';

    protected $table = 'super_admin_audit_logs';

    public $timestamps = false;

    protected $fillable = [
        'admin_email',
        'action',
        'target_type',
        'target_id',
        'summary',
        'changes',
        'ip_address',
        'user_agent',
        'created_at',
    ];

    protected $casts = [
        'changes'    => 'array',
        'created_at' => 'datetime',
    ];

    /**
     * Rejestruje zdarzenie w dzienniku audytu Super Admin HQ.
     * Zabezpieczone blokiem try/catch, aby błąd zapisu logu nie blokował operacji głównej.
     */
    public static function record(
        string $action,
        string $summary,
        ?string $targetType = null,
        ?string $targetId = null,
        ?array $changes = null
    ): void {
        try {
            $request = request();
            $adminEmail = auth('super_admin')->user()?->email ?? 'system@ingastro.pl';

            static::on('mysql')->create([
                'admin_email' => $adminEmail,
                'action'      => $action,
                'target_type' => $targetType,
                'target_id'   => $targetId !== null ? (string) $targetId : null,
                'summary'     => mb_substr($summary, 0, 500),
                'changes'     => !empty($changes) ? $changes : null,
                'ip_address'  => $request?->ip(),
                'user_agent'  => $request?->userAgent() ? mb_substr((string) $request->userAgent(), 0, 1000) : null,
                'created_at'  => now(),
            ]);
        } catch (\Throwable $e) {
            // Ignorujemy błędy audytu (np. przed uruchomieniem migracji), aby nie przerywać działania panelu
        }
    }
}