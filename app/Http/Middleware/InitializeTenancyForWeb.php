<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Stancl\Tenancy\Exceptions\TenantCouldNotBeIdentifiedException;
use Stancl\Tenancy\Middleware\InitializeTenancyBySubdomain;

class InitializeTenancyForWeb
{
    public function __construct(protected InitializeTenancyBySubdomain $inner) {}

    public function handle(Request $request, Closure $next): mixed
    {
        $host = $request->getHost();

        if (in_array($host, config('tenancy.central_domains', []))) {
            return $next($request);
        }

        try {
            return $this->inner->handle($request, $next);
        } catch (TenantCouldNotBeIdentifiedException) {
            abort(404);
        }
    }
}
