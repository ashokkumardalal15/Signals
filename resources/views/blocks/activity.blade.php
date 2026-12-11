@use('App\Support\Fmt')
@php
    $b = $d['breadth'] ?? null;
@endphp
<div class="kv">
    @if ($b)
        <div><div class="k">{{ __('All NSE stocks: advances') }}</div><div class="v chg up">▲ {{ Fmt::num($b['advances'], 0) }}</div></div>
        <div><div class="k">{{ __('Declines') }}</div><div class="v chg down">▼ {{ Fmt::num($b['declines'], 0) }}</div></div>
        <div><div class="k">A/D ratio</div><div class="v">{{ $b['declines'] ? number_format($b['advances'] / $b['declines'], 2) : '—' }}</div></div>
    @endif
    <div><div class="k">{{ __('New 52-week highs') }}</div><div class="v chg up">{{ $d['high52']['count'] ?? '—' }}</div></div>
    <div><div class="k">{{ __('New 52-week lows') }}</div><div class="v chg down">{{ $d['low52']['count'] ?? '—' }}</div></div>
    <div><div class="k">{{ __('Upper / lower circuit') }}</div><div class="v">{{ $d['bands']['upper_count'] ?? '—' }} / {{ $d['bands']['lower_count'] ?? '—' }}</div></div>
</div>

<div class="grid" style="gap:16px">
    @foreach (['high52' => __('New 52-week highs'), 'low52' => __('New 52-week lows')] as $k => $label)
        <div class="span-6">
            <div class="sub-h">{{ $label }}</div>
            <div class="table-wrap"><table class="data compact">
                <thead><tr><th>{{ __('Stock') }}</th><th class="n">LTP</th><th class="n">%</th><th class="n">{{ $k === 'high52' ? __('52W high') : __('52W low') }}</th></tr></thead>
                <tbody>
                @forelse ($d[$k]['top'] ?? [] as $r)
                    <tr><td><strong>{{ $r['symbol'] }}</strong></td><td class="n">{{ Fmt::num($r['ltp']) }}</td><td class="n">{!! Fmt::chg(null, $r['change_pct']) !!}</td><td class="n">{{ Fmt::num($r['level']) }}</td></tr>
                @empty
                    <tr><td colspan="4" class="muted">{{ __('None') }}</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </div>
    @endforeach

    <div class="span-6">
        <div class="sub-h">{{ __('Volume spurts (vs 1-week average)') }}</div>
        <div class="table-wrap"><table class="data compact">
            <thead><tr><th>{{ __('Stock') }}</th><th class="n">LTP</th><th class="n">%</th><th class="n">{{ __('× avg') }}</th><th>{{ __('Turnover') }}</th></tr></thead>
            <tbody>
            @forelse ($d['volume'] ?? [] as $r)
                <tr><td><strong>{{ $r['symbol'] }}</strong></td><td class="n">{{ Fmt::num($r['ltp']) }}</td><td class="n">{!! Fmt::chg(null, $r['change_pct']) !!}</td><td class="n">{{ Fmt::num($r['times_avg'], 1) }}×</td><td class="muted">{{ $r['turnover'] }}</td></tr>
            @empty
                <tr><td colspan="5" class="muted">{{ __('None') }}</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </div>
    <div class="span-6">
        <div class="sub-h">{{ __('Most traded by value') }}</div>
        <div class="table-wrap"><table class="data compact">
            <thead><tr><th>{{ __('Stock') }}</th><th class="n">LTP</th><th class="n">%</th><th class="n">₹ Cr</th></tr></thead>
            <tbody>
            @forelse ($d['value'] ?? [] as $r)
                <tr><td><strong>{{ $r['symbol'] }}</strong></td><td class="n">{{ Fmt::num($r['ltp']) }}</td><td class="n">{!! Fmt::chg(null, $r['change_pct']) !!}</td><td class="n">{{ Fmt::num($r['value_cr'], 0) }}</td></tr>
            @empty
                <tr><td colspan="4" class="muted">{{ __('None') }}</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </div>

    @foreach (['upper' => __('Upper circuit (price band hit)'), 'lower' => __('Lower circuit (price band hit)')] as $k => $label)
        <div class="span-6">
            <div class="sub-h">{{ $label }}</div>
            <div class="table-wrap"><table class="data compact">
                <thead><tr><th>{{ __('Stock') }}</th><th class="n">LTP</th><th class="n">%</th><th class="n">{{ __('Band') }}</th></tr></thead>
                <tbody>
                @forelse (array_slice($d['bands'][$k] ?? [], 0, 5) as $r)
                    <tr><td><strong>{{ $r['symbol'] }}</strong></td><td class="n">{{ Fmt::num($r['ltp']) }}</td><td class="n">{!! Fmt::chg(null, $r['change_pct']) !!}</td><td class="n">{{ Fmt::num($r['band'], 0) }}%</td></tr>
                @empty
                    <tr><td colspan="4" class="muted">{{ __('None') }}</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </div>
    @endforeach
</div>
@if (! empty($d['partial_errors']))
    <p class="muted" style="font-size:12px;margin:10px 0 0">⚠ {{ __('Some parts failed:') }} {{ implode('; ', array_map(fn ($e) => \Illuminate\Support\Str::limit($e, 80), $d['partial_errors'])) }}</p>
@endif
