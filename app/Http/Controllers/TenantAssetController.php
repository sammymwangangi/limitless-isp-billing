<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TenantAssetController extends Controller
{
    public function __invoke(string $path): StreamedResponse
    {
        $tenantDirectories = [
            'portal/'.tenant('id').'/',
            'branding/'.tenant('id').'/',
        ];

        abort_unless(
            Str::startsWith($path, $tenantDirectories),
            404,
        );

        $disk = Storage::disk('public');

        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, [
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
