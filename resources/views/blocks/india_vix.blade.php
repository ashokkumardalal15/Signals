@use('App\Support\Fmt')
<div class="hero">
    <span class="hero-value">{{ Fmt::num($d['last'] ?? null) }}</span>
    {!! Fmt::chg($d['change'] ?? null, $d['change_pct'] ?? null) !!}
</div>
<div class="kv">
    <div><div class="k">Open</div><div class="v">{{ Fmt::num($d['open'] ?? null) }}</div></div>
    <div><div class="k">High</div><div class="v">{{ Fmt::num($d['high'] ?? null) }}</div></div>
    <div><div class="k">Low</div><div class="v">{{ Fmt::num($d['low'] ?? null) }}</div></div>
    <div><div class="k">{{ __('Prev close') }}</div><div class="v">{{ Fmt::num($d['prev_close'] ?? null) }}</div></div>
    @if (isset($d['year_high']))
        <div><div class="k">{{ __('52W range') }}</div><div class="v">{{ Fmt::num($d['year_low']) }} – {{ Fmt::num($d['year_high']) }}</div></div>
    @endif
</div>
