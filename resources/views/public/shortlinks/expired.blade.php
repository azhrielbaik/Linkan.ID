<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <x-seo.meta :title="__('shortlink.expired_title') . ' - Linkan.id'" :noindex="true" />
    <link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --paper: #f6f2ec;
            --sheet: #ffffff;
            --ink: #1c1917;
            --ink-muted: #57534e;
            --ink-soft: #a8a29e;
            --rule: #e5ded4;
            --accent: #f26522;
            --accent-deep: #c84b11;
            --accent-tint: #fff1e8;
            --ease-out: cubic-bezier(0.23, 1, 0.32, 1);
            --ease-in-out: cubic-bezier(0.77, 0, 0.175, 1);
        }

        *, *::before, *::after {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100svh;
            padding: 28px 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--paper);
            color: var(--ink);
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            -webkit-font-smoothing: antialiased;
        }

        /* Asymmetric ticket-stub wrapper — no top stripe, no blur, no glow */
        .ticket {
            position: relative;
            width: 100%;
            max-width: 560px;
            background: var(--sheet);
            border: 1.5px solid var(--ink);
            border-radius: 6px 32px 6px 32px;
            box-shadow: 7px 7px 0 0 #ebe3d7;
            overflow: visible;
            animation: ticketSettle 0.38s var(--ease-out) both;
        }

        .ticket-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 20px 30px;
            border-bottom: 1px solid var(--rule);
        }

        .brand-logo {
            height: 21px;
            width: auto;
            display: block;
        }

        .http-code {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-family: 'JetBrains Mono', ui-monospace, monospace;
            font-size: 11.5px;
            font-weight: 600;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: var(--accent-deep);
        }

        .http-code::before {
            content: '';
            width: 7px;
            height: 7px;
            border-radius: 2px;
            background: var(--accent);
            transform: rotate(45deg);
        }

        .ticket-body {
            display: grid;
            grid-template-columns: 1fr auto;
            align-items: center;
            gap: 28px;
            padding: 36px 30px 34px;
        }

        h1 {
            margin: 0 0 12px;
            font-size: 30px;
            font-weight: 800;
            line-height: 1.12;
            letter-spacing: -0.035em;
            color: var(--ink);
        }

        .expired-desc {
            margin: 0;
            max-width: 36ch;
            font-size: 14.5px;
            line-height: 1.65;
            color: var(--ink-muted);
        }

        .expired-desc strong {
            font-family: 'JetBrains Mono', ui-monospace, monospace;
            font-size: 13px;
            font-weight: 600;
            color: var(--ink);
            background: linear-gradient(transparent 62%, var(--accent-tint) 62%);
            border-bottom: 2px solid var(--accent);
            padding: 0 2px;
            word-break: break-all;
        }

        .hourglass-slot {
            width: 82px;
            height: 82px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            border: 1.5px dashed #d6cdc0;
            border-radius: 18px 4px 18px 4px;
            background: #fcfaf7;
        }

        .hourglass {
            width: 48px;
            height: 48px;
            display: block;
            transform-origin: center;
            animation: hourglassFlip 4s var(--ease-in-out) infinite;
        }

        .sand-top {
            transform-origin: 32px 32px;
            animation: sandDrain 4s linear infinite;
        }

        .sand-bottom {
            transform-origin: 32px 52px;
            animation: sandFill 4s linear infinite;
        }

        .sand-stream {
            transform-origin: 32px 32px;
            animation: sandStream 4s linear infinite;
        }

        /* Perforated tear line with real side notches */
        .perforation {
            position: relative;
            height: 0;
            border-top: 1.5px dashed #d6cdc0;
            margin: 0 14px;
        }

        .perforation::before,
        .perforation::after {
            content: '';
            position: absolute;
            top: -11px;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            background: var(--paper);
            border: 1.5px solid var(--ink);
        }

        .perforation::before {
            left: -24px;
            clip-path: inset(0 0 0 50%);
        }

        .perforation::after {
            right: -24px;
            clip-path: inset(0 50% 0 0);
        }

        .ticket-stub {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px 20px;
            padding: 18px 30px 22px;
        }

        .stub-label {
            font-family: 'JetBrains Mono', ui-monospace, monospace;
            font-size: 11px;
            font-weight: 500;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--ink-soft);
        }

        .stub-value {
            font-family: 'JetBrains Mono', ui-monospace, monospace;
            font-size: 12.5px;
            font-weight: 600;
            color: var(--ink);
            font-variant-numeric: tabular-nums;
        }

        .stub-accent {
            color: var(--accent-deep);
        }

        @keyframes ticketSettle {
            from { opacity: 0; transform: translateY(10px) scale(0.985); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }

        @keyframes hourglassFlip {
            0%, 76% { transform: rotate(0deg); }
            94%, 100% { transform: rotate(180deg); }
        }

        @keyframes sandDrain {
            0% { transform: scaleY(1) scaleX(1); }
            72%, 100% { transform: scaleY(0.05) scaleX(0.3); }
        }

        @keyframes sandFill {
            0% { transform: scaleY(0.08) scaleX(0.6); }
            72%, 100% { transform: scaleY(1) scaleX(1); }
        }

        @keyframes sandStream {
            0%, 70% { opacity: 1; transform: scaleY(1); }
            76%, 100% { opacity: 0; transform: scaleY(0); }
        }

        @keyframes softFade {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        @media (max-width: 520px) {
            body {
                padding: 20px 14px;
            }
            .ticket {
                border-radius: 6px 24px 6px 24px;
                box-shadow: 5px 5px 0 0 #ebe3d7;
            }
            .ticket-head {
                padding: 16px 22px;
            }
            .ticket-body {
                grid-template-columns: 1fr;
                gap: 22px;
                padding: 28px 22px 26px;
            }
            .hourglass-slot {
                order: -1;
                width: 68px;
                height: 68px;
            }
            .hourglass {
                width: 40px;
                height: 40px;
            }
            h1 {
                font-size: 25px;
            }
            .ticket-stub {
                padding: 16px 22px 18px;
                flex-direction: column;
                align-items: flex-start;
                gap: 4px;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .ticket {
                animation: softFade 0.2s ease both;
            }
            .hourglass,
            .sand-top,
            .sand-bottom,
            .sand-stream {
                animation: none;
            }
            .sand-top { transform: scaleY(0.18) scaleX(0.5); }
            .sand-stream { opacity: 0; }
        }
    </style>
</head>
<body>

    <main class="ticket" aria-labelledby="expiredTitle">
        <header class="ticket-head">
            <img src="{{ asset('images/Logo.svg') }}" alt="Linkan.id" class="brand-logo">
            <span class="http-code">410 · {{ __('shortlink.expired_label') }}</span>
        </header>

        <section class="ticket-body">
            <div>
                <h1 id="expiredTitle">{{ __('shortlink.expired_title') }}</h1>
                <p class="expired-desc">{!! __('shortlink.expired_desc', ['url' => '<strong>Linkan.id/' . e($shortlink->slug) . '</strong>']) !!}</p>
            </div>

            <div class="hourglass-slot" role="img" aria-label="{{ __('shortlink.expired_title') }}">
                <svg class="hourglass" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <defs>
                        <clipPath id="hgTopClip">
                            <path d="M18 12 H46 V17 C46 25 38 30 33.5 32 H30.5 C26 30 18 25 18 17 Z"/>
                        </clipPath>
                        <clipPath id="hgBottomClip">
                            <path d="M30.5 32 H33.5 C38 34 46 39 46 47 V52 H18 V47 C18 39 26 34 30.5 32 Z"/>
                        </clipPath>
                    </defs>

                    <path d="M18 12 H46 V17 C46 25 38 30 33.5 32 C38 34 46 39 46 47 V52 H18 V47 C18 39 26 34 30.5 32 C26 30 18 25 18 17 Z"
                          fill="#ffffff" stroke="#1c1917" stroke-width="2.4" stroke-linejoin="round"/>

                    <g clip-path="url(#hgTopClip)">
                        <path class="sand-top" d="M16 14 H48 V32 H16 Z" fill="#f26522"/>
                    </g>

                    <rect class="sand-stream" x="30.8" y="31.5" width="2.4" height="20" rx="1.2" fill="#f26522"/>

                    <g clip-path="url(#hgBottomClip)">
                        <path class="sand-bottom" d="M16 52 Q32 34 48 52 Z" fill="#f26522"/>
                    </g>

                    <rect x="13" y="7" width="38" height="5.5" rx="2.5" fill="#1c1917"/>
                    <rect x="13" y="51.5" width="38" height="5.5" rx="2.5" fill="#1c1917"/>
                </svg>
            </div>
        </section>

        @if($shortlink->expires_at)
            <div class="perforation" aria-hidden="true"></div>
            <footer class="ticket-stub">
                <span class="stub-label">{{ __('shortlink.expired_at_label') }}</span>
                <span class="stub-value"><span class="stub-accent">{{ $shortlink->expires_at->format('d M Y') }}</span> · {{ $shortlink->expires_at->format('H:i') }} {{ $shortlink->expires_at->tzName }}</span>
            </footer>
        @endif
    </main>

</body>
</html>
