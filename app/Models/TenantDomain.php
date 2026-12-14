<?php

namespace App\Models;

use Stancl\Tenancy\Database\Models\Domain as BaseDomain;

class TenantDomain extends BaseDomain
{
    /**
     * Wymuszenie połączenia z bazą centralną SaaS.
     */
    protected $connection = 'mysql';

    protected $table = 'domains';

    public const TYPE_SUBDOMAIN = 'subdomain';
    public const TYPE_CUSTOM    = 'custom';

    public const DNS_PENDING  = 'pending';
    public const DNS_VERIFIED = 'verified';
    public const DNS_MISMATCH = 'mismatch';
    public const DNS_ERROR    = 'error';

    public const SSL_PENDING  = 'pending';
    public const SSL_ACTIVE   = 'active';
    public const SSL_EXPIRING = 'expiring';
    public const SSL_ERROR    = 'error';

    protected $casts = [
        'is_primary'     => 'boolean',
        'dns_checked_at' => 'datetime',
        'dns_records'    => 'array',
        'ssl_expires_at' => 'datetime',
    ];

    public function isCustom(): bool
    {
        return ($this->type ?? self::TYPE_SUBDOMAIN) === self::TYPE_CUSTOM;
    }

    public function isSubdomain(): bool
    {
        return !$this->isCustom();
    }

    public function getSslDaysRemainingAttribute(): ?int
    {
        if (!$this->ssl_expires_at) {
            return null;
        }

        return (int) now()->startOfDay()->diffInDays($this->ssl_expires_at->copy()->startOfDay(), false);
    }
}