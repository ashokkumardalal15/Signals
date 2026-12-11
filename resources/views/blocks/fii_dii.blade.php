@use('App\Support\Fmt')
<div class="card-sub" style="margin-top:-4px">{!! __('Provisional cash-market data for :date', ['date' => '<strong>'.e($d['date'] ?? '—').'</strong>']) !!}</div>
<div class="table-wrap">
<table class="data" style="margin-top:8px">
    <thead><tr><th></th><th class="n">{{ __('Buy') }}</th><th class="n">{{ __('Sell') }}</th><th class="n">Net</th></tr></thead>
    <tbody>
    @foreach (['fii' => 'FII / FPI', 'dii' => 'DII'] as $k => $label)
        @if (isset($d[$k]))
            <tr>
                <td><strong>{{ $label }}</strong></td>
                <td class="n">{{ Fmt::num($d[$k]['buy']) }}</td>
                <td class="n">{{ Fmt::num($d[$k]['sell']) }}</td>
                <td class="n">{!! Fmt::chg($d[$k]['net']) !!}</td>
            </tr>
        @endif
    @endforeach
    @if (isset($d['fii'], $d['dii']))
        <tr>
            <td class="muted">{{ __('Combined') }}</td><td></td><td></td>
            <td class="n">{!! Fmt::chg(($d['fii']['net'] ?? 0) + ($d['dii']['net'] ?? 0)) !!}</td>
        </tr>
    @endif
    </tbody>
</table>
</div>
