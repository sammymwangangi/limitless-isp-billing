<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WorkspaceLoginController extends Controller
{
    public function create()
    {
        return view('workspace-login');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'workspace' => [
                'required', 'string', 'max:63',
                'regex:/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/',
                Rule::notIn(config('platform.reserved_subdomains', [])),
            ],
        ]);

        $scheme = app()->environment('production') ? 'https' : (parse_url(config('app.url'), PHP_URL_SCHEME) ?: 'http');

        return redirect()->away($scheme.'://'.$validated['workspace'].'.'.config('platform.domain').'/admin/login');
    }
}
