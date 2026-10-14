<?php

namespace App\Services;

use App\Models\Router;
use App\Models\RouterConnection;
use App\Services\Radius\RadiusIdentity;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class RouterApi
{
    public function connection(Router $router): RouterConnection
    {
        $connection = RouterConnection::query()
            ->where('tenant_id', RadiusIdentity::tenantId())
            ->where('router_uuid', $router->onboarding_id)
            ->whereNull('revoked_at')->first();

        if (! $connection || ! $router->onboarding_id) {
            throw new RuntimeException('This router has no approved connection for this ISP.');
        }

        return $connection;
    }

    public function request(Router $router, string $command, array $parameters = []): Response
    {
        $allowed = [
            '/system/identity/print', '/system/resource/print', '/ppp/active/print',
            '/ip/hotspot/active/print', '/interface/print',
            '/interface/wireless/registration-table/print', '/interface/monitor-traffic',
        ];
        if (! in_array($command, $allowed, true)) {
            throw new RuntimeException('This router command is not permitted.');
        }
        $connection = $this->connection($router);
        if (! filter_var($connection->source_ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            throw new RuntimeException('An approved IPv4 router address is required.');
        }
        $directory = base_path('storage/app/private/router-certificates');
        if (! is_dir($directory)) { mkdir($directory, 0700, true); }
        $ca = $directory.'/'.$connection->id.'.pem';
        file_put_contents($ca, $connection->certificate_pem, LOCK_EX);

        if (isset($parameters['query'])) {
            $parameters['.query'] = [ltrim($parameters['query'], '?')];
            unset($parameters['query']);
        }
        // Endpoint, certificate and credentials come only from the operator-owned
        // registry. Tenant edits cannot redirect credentials to another server.
        return Http::withBasicAuth($connection->api_username, $connection->api_password)
            ->withOptions(['verify' => $ca, 'allow_redirects' => false])
            ->connectTimeout(3)->timeout(8)->acceptJson()
            ->post('https://'.$connection->source_ip.':'.$connection->https_port.'/rest'.$command, $parameters);
    }

    public function verify(Router $router): bool
    {
        try {
            $response = $this->request($router, '/system/identity/print');
            if (! $response->successful() || ! is_string($response->json('0.name'))) {
                return false;
            }
            $this->connection($router)->update(['verified_at' => now()]);
            $router->update(['connection_verified_at' => now()]);
            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
