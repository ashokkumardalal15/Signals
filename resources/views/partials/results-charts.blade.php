{{-- Results charts in one card: tabs pick the chart, the first one can be a line or bar chart. Values also in the table view. --}}
@php
    $c = $charts;
    $per = ['day' => __('per day'), 'week' => __('per week'), 'month' => __('per month')][$c['bucket']];
    $money = fn ($v) => $v === null ? '—' : \App\Support\Fmt::signed($v, 0);
    $pctTxt = fn ($r) => $r['pct'] === null ? '—' : (int) round($r['pct']).'% ('.$r['hits'].'/'.$r['n'].')';
    $i18n = [
        'up' => __('Strength'), 'down' => __('Weakness'), 'index' => __('Index range'),
        'right' => __('Right'), 'wrong' => __('Wrong'), 'coin' => __('50% = coin toss'),
        'money' => __('₹ on ₹10,000 per reading'), 'readings' => __('stock readings'), 'total' => __('Running total'),
        'avg' => __('average move'),
    ];
    $tabs = [
        'rate' => [__('Right %'), __('Share of readings right at :time next day, :per', ['time' => config('market.outlook.check_at'), 'per' => $per])],
        'pnl' => [__('Gain / loss'), __('Stock readings :per: move in the expected direction, ₹ on ₹10,000 per reading, before costs', ['per' => $per])],
        'cum' => [__('Running total'), __('Gains and losses added up, ₹ on ₹10,000 per reading, before costs')],
        'symbols' => [__('By stock'), __('Stocks listed most often: times right and wrong')],
    ];
@endphp
<section class="card viz-root" id="results-charts" style="margin-bottom:14px">
    <script type="application/json" id="results-chart-data">@json(['points' => $c['points'], 'symbols' => $c['symbols'], 'i18n' => $i18n])</script>
    <div class="card-head">
        <div class="lang-switch viz-tabs" role="tablist" aria-label="{{ __('Chart') }}">
            @foreach ($tabs as $k => [$label])
                <button type="button" role="tab" data-tab="{{ $k }}" @class(['active' => $loop->first]) aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ $label }}</button>
            @endforeach
        </div>
        <div class="lang-switch viz-toggle" role="group" aria-label="{{ __('Chart type') }}">
            <button type="button" data-type="line" class="active" aria-pressed="true">{{ __('Line') }}</button>
            <button type="button" data-type="bar" aria-pressed="false">{{ __('Bars') }}</button>
        </div>
    </div>
    <div class="card-body">
        @foreach ($tabs as $k => [$label, $sub])
            <div class="viz-pane" data-pane="{{ $k }}" @if (! $loop->first) hidden @endif>
                <div class="viz-sub">{{ $sub }}</div>
                @if ($k === 'rate')
                    <div class="viz-legend"><span><i class="ln s1"></i>{{ $i18n['up'] }}</span><span><i class="ln s2"></i>{{ $i18n['down'] }}</span><span><i class="ln s3"></i>{{ $i18n['index'] }}</span><span><i class="ln refk"></i>{{ $i18n['coin'] }}</span></div>
                @elseif ($k === 'pnl')
                    <div class="viz-legend"><span><i class="bx pos"></i>{{ __('Gain') }}</span><span><i class="bx neg"></i>{{ __('Loss') }}</span></div>
                @elseif ($k === 'symbols')
                    <div class="viz-legend"><span><i class="bx pos"></i>{{ __('Right') }}</span><span><i class="bx neg"></i>{{ __('Wrong') }}</span></div>
                @endif
                @if ($k === 'symbols' && ! $c['symbols'])
                    <div class="empty">{{ __('No stock readings in this period.') }}</div>
                @else
                    <div class="viz" data-chart="{{ $k }}" role="img" aria-label="{{ $label }}: {{ $sub }}"></div>
                @endif
            </div>
        @endforeach
        <details class="viz-table">
            <summary>{{ __('Show as table') }}</summary>
            <div class="table-wrap">
                <table class="data compact">
                    <thead><tr>
                        <th>{{ __('Date') }}</th><th class="n">{{ $i18n['up'] }}</th><th class="n">{{ $i18n['down'] }}</th><th class="n">{{ $i18n['index'] }}</th>
                        <th class="n">{{ __('Gain / loss (₹)') }}</th><th class="n">{{ __('Running total (₹)') }}</th>
                    </tr></thead>
                    <tbody>
                    @foreach (array_reverse($c['points']) as $p)
                        <tr><td>{{ $p['label'] }}</td><td class="n">{{ $pctTxt($p['up']) }}</td><td class="n">{{ $pctTxt($p['down']) }}</td><td class="n">{{ $pctTxt($p['index']) }}</td>
                            <td class="n">{{ $money($p['pnl']) }}</td><td class="n">{{ $money($p['cum']) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if ($c['symbols'])
            <div class="table-wrap" style="margin-top:8px">
                <table class="data compact">
                    <thead><tr><th>{{ __('Stock') }}</th><th class="n">{{ __('Right') }}</th><th class="n">{{ __('Wrong') }}</th><th class="n">{{ $i18n['avg'] }}</th></tr></thead>
                    <tbody>
                    @foreach ($c['symbols'] as $s)
                        <tr><td>{{ $s['symbol'] }}</td><td class="n">{{ $s['right'] }}</td><td class="n">{{ $s['wrong'] }}</td><td class="n">{{ \App\Support\Fmt::signed($s['avg'], 2, '%') }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @endif
        </details>
    </div>
</section>
@push('scripts')
<script src="{{ asset('js/results-charts.js') }}?v={{ filemtime(public_path('js/results-charts.js')) }}" defer></script>
@endpush
