<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Stancl\Tenancy\Database\Models\Domain;

class InitializeTenancyForWeb
{
    public function handle(Request $request, Closure $next): mixed
    {
        $host = $request->getHost();

        if (in_array($host, config('tenancy.central_domains', []))) {
            return $next($request);
        }

        if (tenancy()->initialized) {
            return $next($request);
        }

        $subdomain = head(explode('.', $host));

        $domain = Domain::where('domain', $subdomain)->first();

        if (! $domain) {
            Log::warning("InitializeTenancyForWeb: no tenant for subdomain [{$subdomain}] on host [{$host}]");
            abort(404);
        }

        Log::debug("InitializeTenancyForWeb: initializing tenant [{$domain->tenant_id}] for [{$host}]");

        tenancy()->initialize($domain->tenant);

        return $next($request);
    }
}
