@php
    $primaryColor = $settings['primary_color'] ?? '#2563eb';
    $theme = in_array($settings['theme'] ?? null, ['signal', 'compact', 'banner'], true)
        ? $settings['theme']
        : 'signal';
    $selectedPackageId = (string) old(
        'package_id',
        session('portal_selected_package_id', ''),
    );
    $pendingCheckoutId = session('portal_checkout_id');
    $mobilePaymentsConfigured = $mobilePaymentsConfigured ?? false;
    $backgroundImageUrl = ! empty($settings['background_image'])
        ? \Illuminate\Support\Facades\Storage::disk('public')->url($settings['background_image'])
        : null;
    $logoUrl = ! empty($tenant->logo)
        ? \Illuminate\Support\Facades\Storage::disk('public')->url($tenant->logo)
        : null;
@endphp
<!DOCTYPE html>
<html lang="{{ $settings['language'] ?? 'en' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $tenant->name }} Wi-Fi</title>
    <style>
        :root {
            --brand: {{ $primaryColor }};
            --brand-dark: color-mix(in srgb, var(--brand), #000 24%);
            --brand-soft: color-mix(in srgb, var(--brand), #fff 88%);
            --ink: #111827;
            --muted: #64748b;
            --line: #dbe3ee;
            --surface: rgba(255, 255, 255, .96);
        }

        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; }

        body {
            margin: 0;
            min-height: 100vh;
            color: var(--ink);
            background: #e8eef4;
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        }

        button, input { font: inherit; }

        .portal {
            min-height: 100vh;
            padding: 20px;
            background:
                linear-gradient(135deg, rgba(241, 245, 249, .92), rgba(226, 232, 240, .72)),
                @if($backgroundImageUrl)
                    url("{{ $backgroundImageUrl }}") center / cover fixed
                @else
                    radial-gradient(circle at 15% 10%, var(--brand-soft), transparent 32%),
                    linear-gradient(135deg, #f8fafc, #dbe5ef)
                @endif;
        }

        .app {
            width: min(100%, 1080px);
            margin: 0 auto;
        }

        .operator-notice {
            margin: 0 0 10px;
            padding: 10px 14px;
            border: 1px solid color-mix(in srgb, var(--brand), #fff 65%);
            border-radius: 14px;
            color: var(--brand-dark);
            background: var(--brand-soft);
            font-size: 13px;
            font-weight: 700;
            text-align: center;
        }

        .topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 16px 18px;
            border: 1px solid rgba(203, 213, 225, .8);
            border-radius: 20px 20px 0 0;
            background: var(--surface);
            backdrop-filter: blur(18px);
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 11px;
            min-width: 0;
            font-weight: 850;
        }

        .brand-mark {
            width: 40px;
            height: 40px;
            flex: 0 0 40px;
            display: grid;
            place-items: center;
            border-radius: 13px;
            color: #fff;
            background: var(--brand);
            box-shadow: 0 8px 20px color-mix(in srgb, var(--brand), transparent 72%);
        }

        .brand-logo {
            width: 40px;
            height: 40px;
            flex: 0 0 40px;
            border-radius: 13px;
            object-fit: contain;
            background: #fff;
        }

        .brand-name {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .support-link {
            padding: 9px 12px;
            border: 1px solid var(--line);
            border-radius: 999px;
            color: #334155;
            background: #fff;
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
            white-space: nowrap;
        }

        .layout {
            display: grid;
            grid-template-columns: minmax(0, 1.15fr) minmax(320px, .85fr);
            border: 1px solid rgba(203, 213, 225, .8);
            border-top: 0;
            border-radius: 0 0 24px 24px;
            overflow: hidden;
            box-shadow: 0 28px 80px rgba(15, 23, 42, .16);
            background: rgba(248, 250, 252, .94);
            backdrop-filter: blur(18px);
        }

        .catalog { padding: 28px; }
        .checkout-column {
            padding: 28px;
            border-left: 1px solid var(--line);
            background: rgba(255, 255, 255, .84);
        }

        .eyebrow {
            margin: 0 0 7px;
            color: var(--brand-dark);
            font-size: 12px;
            font-weight: 850;
            letter-spacing: .1em;
            text-transform: uppercase;
        }

        h1 {
            margin: 0;
            max-width: 620px;
            font-size: clamp(30px, 5vw, 50px);
            line-height: 1.02;
            letter-spacing: -.035em;
        }

        .intro {
            margin: 12px 0 20px;
            color: #475569;
            line-height: 1.65;
        }

        .steps {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 8px;
            margin-bottom: 24px;
        }

        .step {
            display: flex;
            align-items: center;
            gap: 8px;
            color: var(--muted);
            font-size: 12px;
            font-weight: 700;
        }

        .step-number, .plan-number {
            width: 26px;
            height: 26px;
            flex: 0 0 26px;
            display: grid;
            place-items: center;
            border-radius: 50%;
            color: var(--brand-dark);
            background: var(--brand-soft);
            font-size: 12px;
            font-weight: 850;
        }

        .section-title {
            display: flex;
            align-items: end;
            justify-content: space-between;
            gap: 12px;
            margin: 0 0 10px;
        }

        .section-title h2, .checkout-card h2 {
            margin: 0;
            font-size: 19px;
        }

        .section-title span { color: var(--muted); font-size: 12px; }
        .plans { display: grid; gap: 9px; }

        .plan {
            position: relative;
            display: grid;
            grid-template-columns: auto minmax(0, 1fr) auto;
            align-items: center;
            gap: 12px;
            min-height: 78px;
            padding: 12px;
            border: 1px solid var(--line);
            border-radius: 16px;
            background: #fff;
            cursor: pointer;
            transition: border-color .16s ease, transform .16s ease, box-shadow .16s ease;
        }

        .plan:hover {
            transform: translateY(-1px);
            border-color: color-mix(in srgb, var(--brand), #fff 45%);
            box-shadow: 0 10px 28px rgba(15, 23, 42, .08);
        }

        .plan:has(input:checked) {
            border-color: var(--brand);
            box-shadow: 0 0 0 3px var(--brand-soft);
        }

        .plan input {
            position: absolute;
            opacity: 0;
            pointer-events: none;
        }

        .plan-copy { min-width: 0; }
        .plan-name {
            display: block;
            margin-bottom: 3px;
            overflow: hidden;
            font-size: 15px;
            font-weight: 850;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .plan-meta {
            color: var(--muted);
            font-size: 12px;
            line-height: 1.45;
        }

        .plan-price { text-align: right; }
        .price {
            display: block;
            margin-bottom: 6px;
            font-size: 15px;
            font-weight: 900;
            white-space: nowrap;
        }

        .buy-cta {
            display: inline-flex;
            min-width: 58px;
            justify-content: center;
            padding: 7px 11px;
            border-radius: 10px;
            color: #fff;
            background: var(--brand);
            font-size: 12px;
            font-weight: 850;
        }

        .empty {
            padding: 28px;
            border: 1px dashed #cbd5e1;
            border-radius: 16px;
            color: var(--muted);
            text-align: center;
        }

        .checkout-card {
            position: sticky;
            top: 20px;
        }

        .checkout-lead {
            margin: 7px 0 18px;
            color: var(--muted);
            font-size: 13px;
            line-height: 1.5;
        }

        .selected-plan {
            display: flex;
            justify-content: space-between;
            gap: 14px;
            margin-bottom: 16px;
            padding: 14px;
            border-radius: 15px;
            color: var(--brand-dark);
            background: var(--brand-soft);
        }

        .selected-plan strong, .selected-plan span { display: block; }
        .selected-plan small { color: #64748b; }
        .selected-price { font-weight: 900; white-space: nowrap; }

        .field { margin-bottom: 14px; }
        .field label {
            display: block;
            margin-bottom: 6px;
            color: #334155;
            font-size: 13px;
            font-weight: 800;
        }

        .field input {
            width: 100%;
            min-height: 50px;
            padding: 12px 14px;
            border: 1px solid #cbd5e1;
            border-radius: 13px;
            color: var(--ink);
            background: #fff;
            outline: 0;
        }

        .field input:focus {
            border-color: var(--brand);
            box-shadow: 0 0 0 3px var(--brand-soft);
        }

        .error-text {
            margin: 6px 0 0;
            color: #b91c1c;
            font-size: 12px;
        }

        .terms {
            display: flex;
            align-items: flex-start;
            gap: 9px;
            margin: 12px 0 15px;
            color: #475569;
            font-size: 12px;
            line-height: 1.5;
        }

        .terms input { margin-top: 2px; accent-color: var(--brand); }

        .pay-button {
            width: 100%;
            min-height: 52px;
            border: 0;
            border-radius: 14px;
            color: #fff;
            background: var(--brand);
            font-weight: 850;
            cursor: pointer;
            box-shadow: 0 12px 28px color-mix(in srgb, var(--brand), transparent 72%);
        }

        .pay-button:hover { background: var(--brand-dark); }
        .pay-button:disabled { cursor: not-allowed; opacity: .52; box-shadow: none; }

        .secure-note {
            margin: 10px 0 0;
            color: var(--muted);
            font-size: 11px;
            line-height: 1.45;
            text-align: center;
        }

        .notice {
            margin-bottom: 14px;
            padding: 13px 14px;
            border-radius: 13px;
            font-size: 13px;
            line-height: 1.5;
        }

        .notice-error { color: #991b1b; background: #fee2e2; }
        .notice-success { color: #166534; background: #dcfce7; }
        .notice-pending { color: #854d0e; background: #fef3c7; }

        .payment-state strong { display: block; margin-bottom: 3px; }
        .payment-state[data-state="completed"] { color: #166534; background: #dcfce7; }
        .payment-state[data-state="failed"] { color: #991b1b; background: #fee2e2; }

        details {
            margin-top: 18px;
            border-top: 1px solid var(--line);
            padding-top: 16px;
        }

        summary {
            color: var(--brand-dark);
            font-size: 13px;
            font-weight: 850;
            cursor: pointer;
        }

        .voucher-form { margin-top: 14px; }

        .help {
            margin-top: 18px;
            color: var(--muted);
            font-size: 12px;
            line-height: 1.6;
            text-align: center;
        }

        .help a { color: var(--brand-dark); font-weight: 800; }

        .theme-compact .app { width: min(100%, 720px); }
        .theme-compact .layout { grid-template-columns: 1fr; }
        .theme-compact .checkout-column { border: 0; border-top: 1px solid var(--line); }
        .theme-compact .checkout-card { position: static; }

        .theme-banner .app { width: min(100%, 1180px); }
        .theme-banner h1 { max-width: 720px; }

        @media (max-width: 760px) {
            .portal { padding: 0; background-attachment: scroll; }
            .app { width: 100%; }
            .operator-notice { margin: 8px; }
            .topbar { border-radius: 0; border-left: 0; border-right: 0; }
            .layout {
                grid-template-columns: 1fr;
                border: 0;
                border-radius: 0;
                box-shadow: none;
            }
            .catalog, .checkout-column { padding: 22px 16px; }
            .checkout-column { border-left: 0; border-top: 1px solid var(--line); }
            .checkout-card { position: static; }
            .steps { gap: 4px; }
            .step { display: block; text-align: center; font-size: 10px; }
            .step-number { margin: 0 auto 5px; }
            .support-link { max-width: 46%; overflow: hidden; text-overflow: ellipsis; }
        }

        @media (max-width: 390px) {
            .plan { grid-template-columns: auto minmax(0, 1fr); }
            .plan-price { grid-column: 2; display: flex; align-items: center; justify-content: space-between; text-align: left; }
            .price { margin: 0; }
        }
    </style>
</head>
<body class="theme-{{ $theme }}">
    <main class="portal">
        <div class="app">
            @auth
                <div class="operator-notice">
                    Live subscriber portal — Buy sends a real M-Pesa prompt when payments are configured.
                </div>
            @endauth

            <header class="topbar">
                <div class="brand">
                    @if($logoUrl)
                        <img class="brand-logo" src="{{ $logoUrl }}" alt="{{ $tenant->name }} logo">
                    @else
                        <span class="brand-mark">{{ \Illuminate\Support\Str::of($tenant->name)->substr(0, 1)->upper() }}</span>
                    @endif
                    <span class="brand-name">{{ $tenant->name }}</span>
                </div>

                @if(! empty($settings['support_phone']))
                    <a class="support-link" href="tel:{{ preg_replace('/\s+/', '', $settings['support_phone']) }}">
                        Help: {{ $settings['support_phone'] }}
                    </a>
                @endif
            </header>

            <div class="layout">
                <section class="catalog">
                    <p class="eyebrow">Wi-Fi access</p>
                    <h1>Choose a plan. Get online.</h1>
                    <p class="intro">Select the access package that fits, then approve the payment prompt on your phone.</p>

                    <div class="steps" aria-label="Purchase steps">
                        <div class="step"><span class="step-number">1</span><span>Pick a plan</span></div>
                        <div class="step"><span class="step-number">2</span><span>Pay by phone</span></div>
                        <div class="step"><span class="step-number">3</span><span>Access activates</span></div>
                    </div>

                    <form id="purchase-form" method="POST" action="{{ route('portal.checkout') }}">
                        @csrf

                        <div class="section-title">
                            <h2>Available plans</h2>
                            <span>{{ $packages->count() }} {{ \Illuminate\Support\Str::plural('option', $packages->count()) }}</span>
                        </div>

                        <div class="plans">
                            @forelse($packages as $package)
                                @php
                                    $speed = $package->download_speed ?? $package->speed_mbps;
                                    $isSelected = $selectedPackageId === (string) $package->id;
                                @endphp
                                <label class="plan" data-plan-name="{{ $package->name }}" data-plan-price="KES {{ number_format((float) $package->price) }}" for="package-{{ $package->id }}">
                                    <input
                                        id="package-{{ $package->id }}"
                                        type="radio"
                                        name="package_id"
                                        value="{{ $package->id }}"
                                        @checked($isSelected)
                                        required
                                    >
                                    <span class="plan-number">{{ $loop->iteration }}</span>
                                    <span class="plan-copy">
                                        <span class="plan-name">{{ $package->name }}</span>
                                        <span class="plan-meta">
                                            @if($speed){{ $speed }} Mbps · @endif
                                            {{ $package->validity_days }} {{ \Illuminate\Support\Str::plural('day', $package->validity_days) }} ·
                                            {{ $package->data_cap ? number_format($package->data_cap / 1024, 1).' GB' : 'Unlimited' }}
                                        </span>
                                    </span>
                                    <span class="plan-price">
                                        <span class="price">KES {{ number_format((float) $package->price) }}</span>
                                        <span class="buy-cta">Buy</span>
                                    </span>
                                </label>
                            @empty
                                <div class="empty">No plans are available. Please contact support.</div>
                            @endforelse
                        </div>

                        @error('package_id')
                            <p class="error-text">{{ $message }}</p>
                        @enderror
                    </form>
                </section>

                <aside class="checkout-column" id="checkout">
                    <div class="checkout-card">
                        @if(! ($settings['enabled'] ?? true))
                            <div class="notice notice-error">Purchases are temporarily paused on this portal.</div>
                        @endif

                        @if(session('portal_error'))
                            <div class="notice notice-error">{{ session('portal_error') }}</div>
                        @endif

                        @if(session('portal_success'))
                            <div class="notice notice-success">{{ session('portal_success') }}</div>
                        @endif

                        @if($hotspotReady ?? false)
                            <div class="notice notice-success">
                                Your access is ready. <a href="{{ route('portal.connect') }}">Connect to Wi-Fi</a>
                            </div>
                        @endif

                        @if(session('portal_payment_pending') || $pendingCheckoutId)
                            <div
                                id="payment-state"
                                class="notice notice-pending payment-state"
                                data-state="pending"
                                role="status"
                                aria-live="polite"
                            >
                                <strong>Approve the M-Pesa prompt</strong>
                                <span>{{ session('portal_payment_pending', 'Waiting for M-Pesa confirmation.') }}</span>
                            </div>
                        @endif

                        <h2>Complete your purchase</h2>
                        @if(app(\App\Services\HotspotLogin::class)->enabled())
                            <details open>
                                <summary>Already have an active package? Sign in</summary>
                                <form class="voucher-form" method="POST" action="{{ route('portal.login') }}">
                                    @csrf
                                    <div class="field">
                                        <label for="access-username">Access username</label>
                                        <input id="access-username" name="username" autocomplete="username" required>
                                    </div>
                                    <div class="field">
                                        <label for="access-password">Access password</label>
                                        <input id="access-password" name="password" type="password" autocomplete="current-password" required>
                                    </div>
                                    <button class="pay-button" type="submit">Connect existing package</button>
                                </form>
                            </details>
                        @endif
                        <p class="checkout-lead">Your phone will receive an M-Pesa prompt for the selected amount.</p>

                        <div class="selected-plan" id="selected-plan">
                            <span>
                                <small>Selected plan</small>
                                <strong id="selected-name">Choose a plan</strong>
                            </span>
                            <span class="selected-price" id="selected-price">—</span>
                        </div>

                        <div class="field">
                            <label for="phone">M-Pesa phone number</label>
                            <input
                                id="phone"
                                form="purchase-form"
                                name="phone"
                                inputmode="tel"
                                autocomplete="tel"
                                value="{{ old('phone', session('portal_checkout_phone')) }}"
                                placeholder="0712 345 678"
                                required
                            >
                            @error('phone')
                                <p class="error-text">{{ $message }}</p>
                            @enderror
                        </div>

                        @if($settings['terms_enabled'] ?? false)
                            <label class="terms">
                                <input form="purchase-form" type="checkbox" name="terms" value="1" @checked(old('terms')) required>
                                <span>{{ $settings['terms_content'] ?: 'I agree to the network access terms.' }}</span>
                            </label>
                            @error('terms')
                                <p class="error-text">{{ $message }}</p>
                            @enderror
                        @endif

                        @if(! $mobilePaymentsConfigured)
                            <div class="notice notice-error">Mobile payment has not been configured. Contact support to purchase access.</div>
                        @endif

                        <button
                            id="pay-button"
                            class="pay-button"
                            form="purchase-form"
                            type="submit"
                            @disabled(! ($settings['enabled'] ?? true) || ! $mobilePaymentsConfigured || $packages->isEmpty())
                        >
                            Send M-Pesa prompt
                        </button>
                        <p class="secure-note">You enter your PIN only in the M-Pesa prompt. This portal never asks for it.</p>

                        <details @if($errors->has('code') || $errors->has('identifier')) open @endif>
                            <summary>Have a prepaid voucher?</summary>
                            <form class="voucher-form" method="POST" action="{{ route('portal.voucher.redeem') }}">
                                @csrf
                                <div class="field">
                                    <label for="code">Voucher code</label>
                                    <input id="code" name="code" value="{{ old('code') }}" placeholder="ABCD-1234" required>
                                    @error('code')<p class="error-text">{{ $message }}</p>@enderror
                                </div>
                                <div class="field">
                                    <label for="identifier">Phone or device ID</label>
                                    <input id="identifier" name="identifier" value="{{ old('identifier') }}" placeholder="2547..." required>
                                    @error('identifier')<p class="error-text">{{ $message }}</p>@enderror
                                </div>
                                @if($settings['terms_enabled'] ?? false)
                                    <label class="terms">
                                        <input type="checkbox" name="terms" value="1" required>
                                        <span>I accept the network access terms.</span>
                                    </label>
                                @endif
                                <button class="pay-button" type="submit" @disabled(! ($settings['enabled'] ?? true))>
                                    Redeem voucher
                                </button>
                            </form>
                        </details>

                        <p class="help">
                            Need help?
                            @if(! empty($settings['support_phone']))
                                Call <a href="tel:{{ preg_replace('/\s+/', '', $settings['support_phone']) }}">{{ $settings['support_phone'] }}</a>
                            @endif
                            @if(! empty($settings['support_email']))
                                or email <a href="mailto:{{ $settings['support_email'] }}">{{ $settings['support_email'] }}</a>
                            @endif
                        </p>
                    </div>
                </aside>
            </div>
        </div>
    </main>

    <script>
        (() => {
            const form = document.getElementById('purchase-form');
            const radios = [...document.querySelectorAll('input[name="package_id"]')];
            const selectedName = document.getElementById('selected-name');
            const selectedPrice = document.getElementById('selected-price');
            const payButton = document.getElementById('pay-button');
            const checkout = document.getElementById('checkout');

            const updateSelection = (radio) => {
                if (! radio) {
                    selectedName.textContent = 'Choose a plan';
                    selectedPrice.textContent = '—';
                    return;
                }

                const plan = radio.closest('.plan');
                selectedName.textContent = plan.dataset.planName;
                selectedPrice.textContent = plan.dataset.planPrice;
            };

            radios.forEach((radio) => {
                radio.addEventListener('change', () => updateSelection(radio));

                radio.closest('.plan').querySelector('.buy-cta').addEventListener('click', () => {
                    radio.checked = true;
                    radio.dispatchEvent(new Event('change', { bubbles: true }));

                    if (window.innerWidth <= 760) {
                        checkout.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                });
            });

            updateSelection(radios.find((radio) => radio.checked));

            form?.addEventListener('submit', () => {
                if (! payButton.disabled) {
                    payButton.disabled = true;
                    payButton.textContent = 'Sending prompt…';
                }
            });

            const checkoutId = @json($pendingCheckoutId);
            const paymentState = document.getElementById('payment-state');

            if (! checkoutId || ! paymentState) {
                return;
            }

            let attempts = 0;
            const checkStatus = async () => {
                attempts++;

                try {
                    const response = await fetch(`/portal/payment/${encodeURIComponent(checkoutId)}`, {
                        headers: { 'Accept': 'application/json' },
                        credentials: 'same-origin',
                    });

                    if (! response.ok) {
                        throw new Error('Status request failed');
                    }

                    const result = await response.json();
                    paymentState.dataset.state = result.status;
                    paymentState.querySelector('strong').textContent =
                        result.status === 'completed' ? 'You are ready to connect' :
                        result.status === 'failed' ? 'Payment not completed' :
                        result.status === 'expired' ? 'Package expired' :
                        result.status === 'provisioning' ? 'Preparing your connection' :
                        'Approve the M-Pesa prompt';
                    paymentState.querySelector('span').textContent = result.message;

                    if (result.status === 'completed') {
                        if (result.redirect_url) {
                            setTimeout(() => window.location.assign(result.redirect_url), 1400);
                        }
                        return;
                    }

                    if (result.status === 'failed' || result.status === 'expired') {
                        payButton.disabled = false;
                        payButton.textContent = result.status === 'expired' ? 'Send M-Pesa prompt' : 'Try payment again';
                        return;
                    }
                } catch (error) {
                    if (attempts >= 20) {
                        paymentState.querySelector('span').textContent =
                            'Confirmation is taking longer than expected. Check M-Pesa or contact support.';
                        return;
                    }
                }

                if (attempts < 20) {
                    setTimeout(checkStatus, 3000);
                } else {
                    paymentState.querySelector('span').textContent =
                        'This is taking longer than expected. Refresh this page to check again; do not pay twice.';
                }
            };

            setTimeout(checkStatus, 2500);
        })();
    </script>
</body>
</html>
