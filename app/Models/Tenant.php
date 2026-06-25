<?php

namespace App\Models;

use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;

class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase, HasDomains;

    public static function getCustomColumns(): array
    {
        return [
            'id',
            'name',
            'slug',
            'plan',
            'trial_ends_at',
            'is_active',
            'email',
            'phone',
        ];
    }

    protected $casts = [
        'trial_ends_at' => 'datetime',
        'is_active'     => 'boolean',
        'data'          => 'array',
    ];

    // -------------------------------------------------------------------------
    // Credential helpers — stored in the JSON `data` column
    // -------------------------------------------------------------------------

    public function setDarajaCredentials(array $credentials): void
    {
        $this->update(['data->daraja' => $credentials]);
    }

    public function getDarajaCredentials(): array
    {
        return $this->data['daraja'] ?? [];
    }

    public function setMobilesyncCredentials(array $credentials): void
    {
        $this->update(['data->mobilesync' => $credentials]);
    }

    public function getMobilesyncCredentials(): array
    {
        return $this->data['mobilesync'] ?? [];
    }

    public function setMikrotikCredentials(array $credentials): void
    {
        $this->update(['data->mikrotik' => $credentials]);
    }

    public function getMikrotikCredentials(): array
    {
        return $this->data['mikrotik'] ?? [];
    }

    // -------------------------------------------------------------------------
    // Plan helpers
    // -------------------------------------------------------------------------

    public function isOnTrial(): bool
    {
        return $this->plan === 'trial'
            && $this->trial_ends_at !== null
            && $this->trial_ends_at->isFuture();
    }

    public function hasExpiredTrial(): bool
    {
        return $this->plan === 'trial'
            && $this->trial_ends_at !== null
            && $this->trial_ends_at->isPast();
    }
}
