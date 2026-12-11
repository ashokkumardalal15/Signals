@use('App\Support\Fmt')
@php $prev = $block->previous(); @endphp
<div class="kv wide" style="margin-top:0">
    @foreach (['nifty' => 'NIFTY', 'banknifty' => 'BANKNIFTY'] as $k => $label)
        @if (isset($d[$k]))
            <div>
                <div class="k">{{ $label }} premium</div>
                <div class="v">{!! Fmt::chg($d[$k]['premium'], $d[$k]['premium_pct']) !!}</div>
                <div class="card-sub">Spot {{ Fmt::num($d[$k]['spot']) }} · Fut {{ Fmt::num($d[$k]['future']) }}</div>
                <div class="card-sub">{{ __('vs previous snapshot') }} {!! Fmt::delta($d[$k]['premium'], $prev[$k]['premium'] ?? null, 2) !!}</div>
            </div>
        @endif
    @endforeach
</div>
<details class="more-in">
<summary>{{ __('All contracts') }}</summary>
<div class="table-wrap">
<table class="data compact">
    <thead><tr><th>Contract</th><th class="n">Future</th><th class="n">Spot</th><th class="n">Premium</th><th class="n">Premium %</th><th class="n">OI</th></tr></thead>
    <tbody>
    @foreach (['nifty' => 'NIFTY', 'banknifty' => 'BANKNIFTY'] as $k => $label)
        @foreach ($d[$k]['contracts'] ?? [] as $c)
            <tr>
                <td>{{ $label }} <span class="muted">{{ $c['expiry'] }}</span></td>
                <td class="n">{{ Fmt::num($c['future']) }}</td>
                <td class="n">{{ Fmt::num($d[$k]['spot']) }}</td>
                <td class="n">{!! Fmt::chg($c['premium']) !!}</td>
                <td class="n">{{ Fmt::signed($c['premium_pct'], 3, '%') }}</td>
                <td class="n">{{ Fmt::lakh($c['open_interest'] ?? null) }}</td>
            </tr>
        @endforeach
    @endforeach
    </tbody>
</table>
</div>
</details>
