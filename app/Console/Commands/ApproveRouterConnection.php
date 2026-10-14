<?php

namespace App\Console\Commands;

use App\Models\Router;
use App\Models\RouterConnection;
use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/** Operator-assisted enrollment until the hosted private-network service is deployed. */
class ApproveRouterConnection extends Command
{
    protected $signature = 'router:approve-connection {tenant} {router : Registration UUID} {--config= : Private JSON credentials and certificate paths}';
    protected $description = 'Approve an ISP router address and pinned HTTPS certificate (platform operator only)';

    public function handle(): int
    {
        if (tenancy()->initialized) {
            $this->error('Run this command from the central platform context.');
            return self::FAILURE;
        }
        try {
            $path = $this->option('config');
            if (! $path || ! is_file($path)) { throw new \RuntimeException('A private enrollment JSON file is required.'); }
            $data = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            $validator = Validator::make($data, [
                'source_ip' => ['required', 'ipv4'], 'https_port' => ['required', 'integer', 'between:1,65535'],
                'api_username' => ['required', 'string', 'max:64'], 'api_password' => ['required', 'string', 'min:16'],
                'radius_secret' => ['required', 'string', 'min:16'], 'certificate' => ['required', 'string'],
            ]);
            if ($validator->fails()) { throw new \RuntimeException('Enrollment configuration is incomplete.'); }
            $pem = file_get_contents($data['certificate']);
            if (! openssl_x509_read($pem)) { throw new \RuntimeException('A valid router certificate is required.'); }
            $tenant = Tenant::findOrFail($this->argument('tenant'));
            tenancy()->initialize($tenant);
            $router = Router::where('onboarding_id', $this->argument('router'))->firstOrFail();
            $other = RouterConnection::where('source_ip', $data['source_ip'])
                ->where('router_uuid', '!=', $router->onboarding_id)->exists();
            if ($other) { throw new \RuntimeException('That connection address already belongs to another router.'); }
            RouterConnection::updateOrCreate(
                ['router_uuid' => $router->onboarding_id, 'tenant_id' => $tenant->id],
                [
                    'source_ip' => $data['source_ip'], 'https_port' => $data['https_port'],
                    'api_username' => $data['api_username'], 'api_password' => $data['api_password'],
                    'radius_secret' => $data['radius_secret'], 'certificate_pem' => $pem,
                    'verified_at' => null, 'revoked_at' => null,
                ],
            );
            $router->update(['ip_address' => $data['source_ip'], 'api_port' => $data['https_port'], 'status' => 'pending', 'connection_verified_at' => null]);
            $this->info('Connection assigned to this ISP. Run the connection test before marking setup complete.');
            return self::SUCCESS;
        } catch (\Throwable $e) {
            // Do not log database bindings or credential-bearing HTTP exceptions.
            $this->error('Enrollment failed. Check the tenant, registration ID, unique address, certificate and private configuration.');
            return self::FAILURE;
        } finally {
            if (tenancy()->initialized) { tenancy()->end(); }
        }
    }
}
