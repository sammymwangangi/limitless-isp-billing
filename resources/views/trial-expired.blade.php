<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-50">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Trial Ended — Limitless ISP</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="h-full flex items-center justify-center p-6">

<div class="max-w-lg w-full text-center">

    <div class="w-16 h-16 rounded-full bg-amber-100 flex items-center justify-center mx-auto mb-6">
        <svg class="w-8 h-8 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
        </svg>
    </div>

    <h1 class="text-3xl font-bold text-slate-900 mb-2">Your trial has ended</h1>

    @if(function_exists('tenant') && tenant())
        <p class="text-slate-500 mb-1">
            <strong class="text-slate-700">{{ tenant('name') }}</strong> — your 14-day free trial expired
            @if(tenant()->trial_ends_at)
                on <strong>{{ tenant()->trial_ends_at->format('d M Y') }}</strong>
            @endif.
        </p>
    @endif

    <p class="text-slate-500 mb-8">
        Upgrade to keep your ISP running. Your data is safe — we'll never delete it.
    </p>

    <div class="grid sm:grid-cols-2 gap-4 mb-8">
        <div class="rounded-xl border border-slate-200 bg-white p-6 text-left">
            <div class="text-sm font-semibold text-violet-600 mb-1">Starter</div>
            <div class="text-2xl font-bold text-slate-900 mb-1">KES 2,000<span class="text-base font-normal text-slate-400">/mo</span></div>
            <p class="text-sm text-slate-500 mb-4">Up to 50 active subscribers. Flat fee — predictable cost.</p>
            <a href="mailto:billing@limitless.co.ke?subject=Upgrade%20to%20Starter"
               class="block text-center rounded-lg bg-violet-600 hover:bg-violet-700 text-white text-sm font-semibold py-2 transition">
                Request Starter by email
            </a>
        </div>

        <div class="rounded-xl border-2 border-violet-600 bg-white p-6 text-left relative">
            <span class="absolute -top-3 left-4 bg-violet-600 text-white text-xs font-semibold px-2 py-0.5 rounded-full">Popular</span>
            <div class="text-sm font-semibold text-violet-600 mb-1">Growth</div>
            <div class="text-2xl font-bold text-slate-900 mb-1">KES 25<span class="text-base font-normal text-slate-400">/subscriber/mo</span></div>
            <p class="text-sm text-slate-500 mb-4">Up to 500 subscribers. Scales as your business grows.</p>
            <a href="mailto:billing@limitless.co.ke?subject=Upgrade%20to%20Growth"
               class="block text-center rounded-lg bg-violet-600 hover:bg-violet-700 text-white text-sm font-semibold py-2 transition">
                Request Growth by email
            </a>
        </div>
    </div>

    <p class="text-sm text-slate-500 mb-4">
        Plan upgrades are arranged by email. These buttons open your email app to contact billing.
    </p>

    <p class="text-sm text-slate-400">
        Need help or a custom plan?
        <a href="mailto:support@limitless.co.ke" class="text-violet-600 hover:underline">Contact us</a>
    </p>

</div>

</body>
</html>
