<?php

namespace App\Services;

use App\Models\Router;
use App\Services\Radius\RadiusIdentity;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

final class RouterRegistration
{
    public function save(array $data, ?Router $router = null): Router
    {
        RadiusIdentity::tenantId();
        $safe = Arr::only($data, ['name', 'type', 'location', 'description']);
        if ($router) {
            // A model retained across ISP switches must not update a same-ID row.
            $current = Router::where('onboarding_id', $router->onboarding_id)->firstOrFail();
            $current->update($safe);
            return $current;
        }

        return Router::create($safe + [
            'nas_identifier' => 'router-'.Str::uuid(),
            'status' => 'pending', 'api_port' => 443,
        ]);
    }
}
