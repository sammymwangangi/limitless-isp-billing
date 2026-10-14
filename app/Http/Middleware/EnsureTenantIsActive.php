<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureTenantIsActive
{
    public function handle(Request $request, Closure $next): mixed
    {
        if (! function_exists('tenant') || ! tenant()) {
            return $next($request);
        }

        $tenant = tenant();

        $trialExpired = $tenant->plan === 'trial'
            && $tenant->trial_ends_at
            && $tenant->trial_ends_at->isPast();

        if (! $tenant->is_active || $trialExpired) {
            return redirect('/trial-expired');
        }

        return $next($request);
    }
}
