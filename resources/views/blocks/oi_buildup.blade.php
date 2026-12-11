@use('App\Support\Fmt')
@php
    $names = [
        'long_buildup' => [__('Long buildup'), __('price ▲ · OI ▲'), 'up'],
        'short_buildup' => [__('Short buildup'), __('price ▼ · OI ▲'), 'down'],
        'short_covering' => [__('Short covering'), __('price ▲ · OI ▼'), 'up'],
        'long_unwinding' => [__('Long unwinding'), __('price ▼ · OI ▼'), 'down'],
    ];
    $tag = fn ($b) => $b ? '<span class="chg '.$names[$b][2].'">'.e($names[$b][0]).'</span>' : '<span class="muted">—</span>';
@endphp
<div class="kv">
    @foreach ($names as $k => [$label, $rule])
        <div><div class="k">{{ $label }} <span class="muted">({{ $rule }})</span></div><div class="v">{{ $d['counts'][$k] ?? 0 }}</div></div>
    @endforeach
</div>
<p class="muted" style="margin:0 0 4px;font-size:12px">{{ __('Count of F&O stocks with OI spurts (:n) whose price change NSE lists today.', ['n' => $d['stocks_total'] ?? 0]) }}</p>

<div class="grid" style="gap:16px">
    @foreach (['oi_up' => __('Stocks: biggest OI increase'), 'oi_down' => __('Stocks: biggest OI decrease')] as $k => $label)
        <div class="span-6">
            <div class="sub-h">{{ $label }}</div>
            <div class="table-wrap">
            <table class="data compact">
                <thead><tr><th>{{ __('Stock') }}</th><th class="n">{{ __('Price') }}</th><th class="n">{{ __('Price %') }}</th><th class="n">{{ __('OI chg %') }}</th><th>{{ __('Type') }}</th></tr></thead>
                <tbody>
                @forelse ($d[$k] ?? [] as $r)
                    <tr>
                        <td><strong>{{ $r['symbol'] }}</strong></td>
                        <td class="n">{{ Fmt::num($r['price']) }}</td>
                        <td class="n">{!! $r['change_pct'] !== null ? Fmt::chg(null, $r['change_pct']) : '<span class="muted">—</span>' !!}</td>
                        <td class="n">{{ Fmt::signed($r['oi_change_pct'], 1, '%') }}</td>
                        <td>{!! $tag($r['buildup']) !!}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="muted">{{ __('None') }}</td></tr>
                @endforelse
                </tbody>
            </table>
            </div>
        </div>
    @endforeach
</div>

@foreach (['NIFTY', 'BANKNIFTY'] as $sym)
    <div class="sub-h">{{ __(':sym options: biggest OI moves', ['sym' => $sym]) }}</div>
    <div class="table-wrap">
    <table class="data compact">
        <thead><tr><th>{{ __('Type') }}</th><th>{{ __('Contract') }}</th><th class="n">LTP</th><th class="n">{{ __('Price %') }}</th><th class="n">{{ __('OI change') }}</th><th class="n">{{ __('OI chg %') }}</th></tr></thead>
        <tbody>
        @php $any = false; @endphp
        @foreach ($names as $b => $_)
            @foreach ($d['options'][$sym][$b] ?? [] as $r)
                @php $any = true; @endphp
                <tr>
                    <td>{!! $tag($b) !!}</td>
                    <td><strong>{{ Fmt::num($r['strike'], 0) }} {{ $r['type'] }}</strong> <span class="muted">{{ $r['expiry'] }}</span></td>
                    <td class="n">{{ Fmt::num($r['ltp']) }}</td>
                    <td class="n">{!! Fmt::chg(null, $r['change_pct']) !!}</td>
                    <td class="n">{{ Fmt::signed($r['oi_change'], 0) }}</td>
                    <td class="n">{{ Fmt::signed($r['oi_change_pct'], 1, '%') }}</td>
                </tr>
            @endforeach
        @endforeach
        @unless ($any)<tr><td colspan="6" class="muted">{{ __('None') }}</td></tr>@endunless
        </tbody>
    </table>
    </div>
@endforeach
<p class="muted" style="margin:10px 0 0;font-size:12px">{{ __('These labels only describe how price and open interest moved together today. They are not a forecast.') }}</p>
