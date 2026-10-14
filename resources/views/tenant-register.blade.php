<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-50">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Start Your Free Trial — Limitless ISP</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="h-full">

<div class="min-h-full flex">

    {{-- Left panel --}}
    <div class="hidden lg:flex lg:w-1/2 bg-violet-700 flex-col justify-between p-12">
        <div>
            <span class="text-white text-2xl font-bold tracking-tight">Limitless ISP</span>
        </div>
        <div class="text-white">
            <h2 class="text-4xl font-bold leading-snug mb-6">
                Your ISP.<br>Your Paybill.<br>Your brand.
            </h2>
            <ul class="space-y-3 text-violet-200 text-lg">
                <li class="flex items-center gap-2">
                    <svg class="w-5 h-5 text-violet-300" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 00-1.414 0L8 12.586 4.707 9.293a1 1 0 00-1.414 1.414l4 4a1 1 0 001.414 0l8-8a1 1 0 000-1.414z" clip-rule="evenodd"/></svg>
                    Own M-Pesa Paybill — payments go straight to your account
                </li>
                <li class="flex items-center gap-2">
                    <svg class="w-5 h-5 text-violet-300" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 00-1.414 0L8 12.586 4.707 9.293a1 1 0 00-1.414 1.414l4 4a1 1 0 001.414 0l8-8a1 1 0 000-1.414z" clip-rule="evenodd"/></svg>
                    Own SMS Sender ID — customers see your name, not ours
                </li>
                <li class="flex items-center gap-2">
                    <svg class="w-5 h-5 text-violet-300" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 00-1.414 0L8 12.586 4.707 9.293a1 1 0 00-1.414 1.414l4 4a1 1 0 001.414 0l8-8a1 1 0 000-1.414z" clip-rule="evenodd"/></svg>
                    MikroTik integration out of the box
                </li>
                <li class="flex items-center gap-2">
                    <svg class="w-5 h-5 text-violet-300" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 00-1.414 0L8 12.586 4.707 9.293a1 1 0 00-1.414 1.414l4 4a1 1 0 001.414 0l8-8a1 1 0 000-1.414z" clip-rule="evenodd"/></svg>
                    14-day free trial — no credit card required
                </li>
            </ul>
        </div>
        <p class="text-violet-400 text-sm">© {{ date('Y') }} Limitless ISP. All rights reserved.</p>
    </div>

    {{-- Right panel — signup form --}}
    <div class="flex-1 flex items-center justify-center p-8">
        <div class="w-full max-w-md">
            <div class="mb-8">
                <h1 class="text-3xl font-bold text-slate-900">Start your free trial</h1>
                <p class="mt-1 text-slate-500">14 days free, no credit card needed.</p>
            </div>

            @if ($errors->any())
                <div class="mb-6 rounded-lg bg-red-50 border border-red-200 p-4 text-sm text-red-700">
                    <ul class="list-disc list-inside space-y-1">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('register') }}" class="space-y-5">
                @csrf

                <div>
                    <label for="name" class="block text-sm font-medium text-slate-700 mb-1">ISP / Company Name</label>
                    <input
                        id="name"
                        name="name"
                        type="text"
                        value="{{ old('name') }}"
                        required
                        autocomplete="organization"
                        placeholder="Fastnet Broadband"
                        class="w-full rounded-lg border border-slate-300 px-4 py-2.5 text-slate-900 placeholder-slate-400 focus:border-violet-500 focus:ring-2 focus:ring-violet-200 outline-none transition"
                    >
                </div>

                <div>
                    <label for="slug" class="block text-sm font-medium text-slate-700 mb-1">Subdomain</label>
                    <div class="flex rounded-lg border border-slate-300 overflow-hidden focus-within:border-violet-500 focus-within:ring-2 focus-within:ring-violet-200 transition">
                        <input
                            id="slug"
                            name="slug"
                            type="text"
                            value="{{ old('slug') }}"
                            required
                            placeholder="fastnet"
                            class="flex-1 px-4 py-2.5 text-slate-900 placeholder-slate-400 outline-none"
                        >
                        <span class="flex items-center px-4 bg-slate-100 text-slate-500 text-sm border-l border-slate-300 whitespace-nowrap">.{{ config('platform.domain') }}</span>
                    </div>
                    <p id="slug-preview" class="mt-1 text-xs text-violet-600 hidden">
                        Your dashboard: <strong id="slug-url"></strong>
                    </p>
                </div>

                <div>
                    <label for="email" class="block text-sm font-medium text-slate-700 mb-1">Email Address</label>
                    <input
                        id="email"
                        name="email"
                        type="email"
                        value="{{ old('email') }}"
                        required
                        autocomplete="email"
                        placeholder="admin@fastnet.co.ke"
                        class="w-full rounded-lg border border-slate-300 px-4 py-2.5 text-slate-900 placeholder-slate-400 focus:border-violet-500 focus:ring-2 focus:ring-violet-200 outline-none transition"
                    >
                </div>

                <div>
                    <label for="phone" class="block text-sm font-medium text-slate-700 mb-1">Phone <span class="text-slate-400">(optional)</span></label>
                    <input
                        id="phone"
                        name="phone"
                        type="tel"
                        value="{{ old('phone') }}"
                        placeholder="+254 700 000 000"
                        class="w-full rounded-lg border border-slate-300 px-4 py-2.5 text-slate-900 placeholder-slate-400 focus:border-violet-500 focus:ring-2 focus:ring-violet-200 outline-none transition"
                    >
                </div>

                <div>
                    <label for="password" class="block text-sm font-medium text-slate-700 mb-1">Password</label>
                    <input
                        id="password"
                        name="password"
                        type="password"
                        required
                        autocomplete="new-password"
                        placeholder="Min. 8 characters"
                        class="w-full rounded-lg border border-slate-300 px-4 py-2.5 text-slate-900 placeholder-slate-400 focus:border-violet-500 focus:ring-2 focus:ring-violet-200 outline-none transition"
                    >
                </div>

                <div>
                    <label for="password_confirmation" class="block text-sm font-medium text-slate-700 mb-1">Confirm Password</label>
                    <input
                        id="password_confirmation"
                        name="password_confirmation"
                        type="password"
                        required
                        autocomplete="new-password"
                        class="w-full rounded-lg border border-slate-300 px-4 py-2.5 text-slate-900 placeholder-slate-400 focus:border-violet-500 focus:ring-2 focus:ring-violet-200 outline-none transition"
                    >
                </div>

                <button
                    type="submit"
                    class="w-full rounded-lg bg-violet-600 hover:bg-violet-700 active:bg-violet-800 text-white font-semibold py-3 transition"
                >
                    Create my ISP account →
                </button>
            </form>

            <p class="mt-6 text-center text-sm text-slate-500">
                Already have an account?
                <a href="{{ route('workspace.login', [], false) }}" class="text-violet-600 hover:underline">Sign in</a>
            </p>
        </div>
    </div>

</div>

<script>
    // Auto-slugify name into subdomain field
    const nameInput = document.getElementById('name');
    const slugInput = document.getElementById('slug');
    const slugPreview = document.getElementById('slug-preview');
    const slugUrl = document.getElementById('slug-url');

    nameInput.addEventListener('input', function () {
        if (slugInput.dataset.manual) return;
        const slug = this.value
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-|-$/g, '');
        slugInput.value = slug;
        updatePreview(slug);
    });

    slugInput.addEventListener('input', function () {
        this.dataset.manual = '1';
        updatePreview(this.value);
    });

    function updatePreview(slug) {
        if (slug) {
            slugUrl.textContent = slug + '.' + @js(config('platform.domain')) + '/admin/getting-started';
            slugPreview.classList.remove('hidden');
        } else {
            slugPreview.classList.add('hidden');
        }
    }

    // Show preview on load if old value exists
    if (slugInput.value) updatePreview(slugInput.value);
</script>

</body>
</html>
