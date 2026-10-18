<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in — Fastnet ISP Billing</title>
    <link rel="stylesheet" href="{{ asset('css/fastnet-landing.css') }}?v={{ filemtime(public_path('css/fastnet-landing.css')) }}">
    <style>
        body { background: #f2f7fb; }
        .login-card { max-width: 490px; margin: 70px auto; padding: 36px; background: white; border: 1px solid var(--line); border-radius: 12px; }
        .login-card .brand { margin-bottom: 24px; }
        .login-card h1 { font-size: 32px; letter-spacing: -1px; }
        .login-card p { color: var(--muted); font-size: 12px; }
        label { display: block; font-weight: 600; margin-bottom: 8px; }
        input { width: 100%; padding: 13px; font: inherit; border: 1px solid #cbd5e1; border-radius: 6px; }
        input:focus-visible { outline: 2px solid var(--blue); outline-offset: 2px; }
        .workspace-domain { overflow-wrap: anywhere; margin-top: 8px; }
        .error { color: #b91c1c !important; margin-top: 8px; }
        .login-card .button { width: 100%; margin: 14px 0 24px; }
        .login-card .text-link { color: var(--blue); }
        @media(max-width: 540px) { .login-card { margin: 30px 18px; padding: 25px; } }
    </style>
</head>
<body>
<main class="login-card">
    <a class="brand" href="{{ url('/') }}"><img src="{{ asset('brand/fastnet-logo.png') }}" alt="Fastnet ISP Billing System" width="1672" height="941"></a>
    <h1>Sign in to your ISP</h1>
    <p>Enter the workspace subdomain you chose when registering. You’ll sign in securely on your ISP’s own login page.</p>
    <form method="POST" action="{{ route('workspace.login.submit', [], false) }}">
        @csrf
        <label for="workspace">Workspace subdomain</label>
        <input id="workspace" name="workspace" value="{{ old('workspace') }}" placeholder="e.g. fastnet" required maxlength="63" pattern="[a-z0-9]+(?:-[a-z0-9]+)*" autocomplete="off" autocapitalize="none" spellcheck="false" aria-describedby="workspace-help @error('workspace') workspace-error @enderror" @error('workspace') aria-invalid="true" @enderror>
        <p id="workspace-help" class="workspace-domain">Your address: workspace.{{ config('platform.domain') }}</p>
        @error('workspace')<p id="workspace-error" class="error" role="alert">{{ $message }}</p>@enderror
        <button class="button" type="submit">Continue to sign in <span aria-hidden="true">↗</span></button>
    </form>
    <p>Already have your workspace address? You can also open it directly in your browser.</p>
    <a class="text-link" href="{{ route('register.create', [], false) }}">Create an ISP account →</a>
</main>
</body>
</html>
