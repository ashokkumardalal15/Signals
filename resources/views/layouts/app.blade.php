<!DOCTYPE html>
<html lang="{{ ['hinglish' => 'hi-Latn', 'hi' => 'hi'][app()->getLocale()] ?? 'en' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') · Signals</title>
    <meta name="theme-color" content="#1757ac">
    <meta name="description" content="Read-only pre-market analysis dashboard for NIFTY 50 and Bank NIFTY.">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="icon" type="image/png" sizes="192x192" href="{{ asset('icons/icon-192.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('icons/apple-touch-icon.png') }}">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Signals">
    <script>
        (function () {
            var t = localStorage.getItem('theme');
            if (!t) t = matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
            document.documentElement.setAttribute('data-theme', t);
        })();
    </script>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
</head>
<body>
@auth
<header class="topbar">
    <a href="{{ route('dashboard') }}" class="brand">
        <span class="brand-mark">◆</span>
        <span>Signals<small>{{ __('NIFTY · BANKNIFTY · read-only') }}</small></span>
    </a>
    <nav class="nav">
        <a href="{{ route('dashboard') }}" @class(['active' => request()->routeIs('dashboard')])>Dashboard</a>
        <a href="{{ route('watch') }}" @class(['active' => request()->routeIs('watch')])>{{ __('Next day') }}</a>
        <a href="{{ route('results') }}" @class(['active' => request()->routeIs('results')])>{{ __('Results') }}</a>
        <a href="{{ route('journal.index') }}" @class(['active' => request()->routeIs('journal.*')])>Journal</a>
        <a href="{{ route('backtest') }}" @class(['active' => request()->routeIs('backtest')])>Backtest</a>
        <a href="{{ route('news.index') }}" @class(['active' => request()->routeIs('news.*')])>{{ __('News') }}</a>
    </nav>
    <div class="spacer"></div>
    <div class="tools">
        <span class="clock-wrap"><span class="hide-sm">IST</span> <span class="clock" id="clock">--:--:--</span></span>
        @include('partials.lang-switch')
        <button class="btn btn-sm" type="button" id="themeBtn" aria-label="{{ __('Toggle dark mode') }}" title="{{ __('Toggle dark mode') }}">◐</button>
        <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn btn-sm" type="submit">Logout</button></form>
    </div>
</header>
@endauth

<main class="@yield('main-class', 'page')">
    @yield('content')
</main>

<script>
    (function () {
        var c = document.getElementById('clock');
        if (c) {
            var f = new Intl.DateTimeFormat('en-IN', {timeZone: 'Asia/Kolkata', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false});
            var tick = function () { c.textContent = f.format(new Date()); };
            tick(); setInterval(tick, 1000);
        }
        var b = document.getElementById('themeBtn');
        if (b) b.addEventListener('click', function () {
            var t = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            document.documentElement.setAttribute('data-theme', t);
            localStorage.setItem('theme', t);
        });
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function () {
                // update() makes browsers that still hold an older worker switch to this one right away.
                navigator.serviceWorker.register('{{ asset('sw.js') }}').then(function (r) { return r.update(); }).catch(function () {});
            });
        }
    })();
</script>
@auth
<script>window.SIG_POP = {!! json_encode(['url' => route('intraday'), 'noData' => __('No prices stored for this day.'), 'asExpected' => __('as expected'), 'against' => __('against'), 'session' => __('Prices on'), 'line' => __('grey line = pick-day close')], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) !!};</script>
<script src="{{ asset('js/pop.js') }}?v={{ filemtime(public_path('js/pop.js')) }}" defer></script>
@endauth
@stack('scripts')
</body>
</html>
