@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
@php
    $order = ['indices', 'gift_nifty', 'india_vix', 'futures_premium', 'option_chain_nifty', 'option_chain_banknifty', 'fii_dii', 'us_markets', 'asia_markets', 'commodities_fx'];
@endphp
<div class="page-head">
    <div>
        <h1>Pre-market dashboard</h1>
        <p>{{ __('NIFTY 50 & Bank NIFTY · raw signals with per-block timestamps (IST)') }}</p>
    </div>
    <div class="tools">
        <label class="toggle"><input type="checkbox" id="autoRefresh"> {{ __('Auto-refresh 60s') }}</label>
        <button class="btn" type="button" id="refreshAll">↻ {{ __('Refresh all') }}</button>
    </div>
</div>
<div class="notice" role="note">ⓘ <span><strong>{{ __('Information only.') }}</strong> {{ __('Raw market data, no buy/sell recommendations, and this app never places orders. Public sources (NSE, Yahoo) are unofficial and may be delayed or blocked.') }}</span></div>

<div class="grid" id="blocks">
    @foreach ($order as $key)
        @isset($blocks[$key])
            @include('partials.card', ['block' => $blocks[$key]])
        @endisset
    @endforeach
</div>
@endsection

@push('scripts')
<script>
(function () {
    var base = @json(url('/blocks'));
    var inFlight = {};

    function refresh(key) {
        if (inFlight[key]) return inFlight[key];
        var card = document.querySelector('[data-block="' + key + '"]');
        if (card) card.setAttribute('aria-busy', 'true');
        inFlight[key] = fetch(base + '/' + encodeURIComponent(key), {
            headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html'},
            credentials: 'same-origin', cache: 'no-store'
        }).then(function (r) {
            if (r.redirected || r.status === 401 || r.status === 419) { location.reload(); return; }
            if (!r.ok) throw new Error('HTTP ' + r.status);
            return r.text();
        }).then(function (html) {
            var current = document.querySelector('[data-block="' + key + '"]');
            if (html && current) {
                var t = document.createElement('template');
                t.innerHTML = html.trim();
                var fresh = t.content.firstElementChild;
                if (fresh) { fresh.setAttribute('data-needs-refresh', '0'); fresh.setAttribute('aria-busy', 'false'); current.replaceWith(fresh); }
            }
        }).catch(function () {
            var c = document.querySelector('[data-block="' + key + '"]');
            if (c) { c.setAttribute('aria-busy', 'false'); var s = c.querySelector('[data-role="status"]'); if (s) s.textContent = @json(__('Offline')); }
        }).finally(function () { delete inFlight[key]; });
        return inFlight[key];
    }

    function allKeys() { return Array.prototype.map.call(document.querySelectorAll('[data-block]'), function (c) { return c.dataset.block; }); }

    // First paint is from stored data; refresh only what is older than the cache TTL, all in parallel.
    document.querySelectorAll('[data-needs-refresh="1"]').forEach(function (c) { refresh(c.dataset.block); });

    document.getElementById('refreshAll').addEventListener('click', function () { allKeys().forEach(refresh); });
    document.getElementById('blocks').addEventListener('click', function (e) {
        var b = e.target.closest('[data-refresh]');
        if (b) refresh(b.getAttribute('data-refresh'));
    });

    var box = document.getElementById('autoRefresh');
    box.checked = localStorage.getItem('autoRefresh') !== '0';
    box.addEventListener('change', function () { localStorage.setItem('autoRefresh', box.checked ? '1' : '0'); });
    setInterval(function () {
        if (box.checked && document.visibilityState === 'visible' && navigator.onLine !== false) allKeys().forEach(refresh);
    }, 60000);
})();
</script>
@endpush
