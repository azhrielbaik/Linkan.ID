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
    <link rel="stylesheet" href="{{ asset('css/pages/shortlink-expired.css') }}?v={{ file_exists(public_path('css/pages/shortlink-expired.css')) ? filemtime(public_path('css/pages/shortlink-expired.css')) : '1.0' }}">
</head>
<body>

    <main class="ticket" aria-labelledby="expiredTitle">
        <header class="ticket-head">
            <img src="{{ asset('images/Logo.svg') }}" alt="Linkan.id" class="brand-logo">
            <span class="http-code">410 · {{ __('shortlink.expired_label') }}</span>
        </header>

        <section class="ticket-body">
            <div>
                <h1 id="expiredTitle" class="ticket-title">{{ __('shortlink.expired_title') }}</h1>
                <p class="expired-desc">{!! __('shortlink.expired_desc', ['url' => '<strong>Linkan.id/' . e($shortlink->slug) . '</strong>']) !!}</p>
            </div>

            @include('public.shortlinks.partials._hourglass')
        </section>

        @if($shortlink->expires_at)
            <div class="perforation" aria-hidden="true"></div>
            <footer class="ticket-stub">
                <span class="stub-label">{{ __('shortlink.expired_at_label') }}</span>
                <span class="stub-value">
                    <span class="stub-accent">{{ $shortlink->expires_at->format('d M Y') }}</span> · {{ $shortlink->expires_at->format('H:i') }} {{ $shortlink->expires_at->tzName }}
                </span>
            </footer>
        @endif
    </main>

</body>
</html>
