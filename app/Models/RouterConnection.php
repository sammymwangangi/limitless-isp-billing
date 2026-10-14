<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Platform-owned trust registry. Never expose this model as a tenant resource. */
class RouterConnection extends Model
{
    use HasUuids;

    protected $guarded = ['id'];
    protected $hidden = ['api_password', 'radius_secret', 'certificate_pem'];
    protected $casts = [
        'api_password' => 'encrypted', 'radius_secret' => 'encrypted',
        'verified_at' => 'datetime', 'revoked_at' => 'datetime',
    ];

    public function getConnectionName(): ?string
    {
        return config('tenancy.database.central_connection');
    }
}
