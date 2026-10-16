<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Stancl\Tenancy\Database\Models\Domain;

class TlsAskController
{
    public function __invoke(Request $request)
    {
        $host = strtolower((string) $request->query('domain'));
        $central = strtolower((string) config('platform.domain'));

        if ($host === $central || $host === "www.{$central}") {
            return response('ok');
        }

        $suffix = ".{$central}";
        if (! str_ends_with($host, $suffix)) {
            abort(404);
        }

        $label = substr($host, 0, -strlen($suffix));

        abort_if(str_contains($label, '.') || ! Domain::where('domain', $label)->exists(), 404);

        return response('ok');
    }
}
