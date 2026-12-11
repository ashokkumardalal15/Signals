@extends('layouts.app')
@section('title', __('Next day'))
@section('content')
@use('App\Support\Fmt')
<div class="page-head">
    <div>
        <h1>{{ __('Next-day watch') }}</h1>
        <p>{{ __("Today's movers, open interest, option chains and stocks in the news, to review before tomorrow's open.") }}</p>
    </div>
    <div class="tools">
        <div class="lang-switch" role="tablist">
            <a href="{{ route('watch') }}">{{ __('Short view') }}</a>
            <a href="{{ route('watch', ['view' => 'full']) }}" class="active" aria-current="page">{{ __('Full details') }}</a>
        </div>
        <label class="toggle"><input type="checkbox" id="autoRefresh"> {{ __('Auto-refresh 60s') }}</label>
        <button class="btn" type="button" id="refreshAll">↻ {{ __('Refresh all') }}</button>
        <form method="POST" action="{{ route('watch.mail') }}">@csrf<button class="btn" type="submit" title="{{ __('Daily e-mail Mon–Fri at :time IST', ['time' => config('market.mail.at')]) }}">✉ {{ __('E-mail now') }}</button></form>
    </div>
</div>
<div class="muted" style="font-size:12px;margin:-8px 0 12px;text-align:right">
    {{ __('Daily e-mail Mon–Fri at :time IST', ['time' => config('market.mail.at')]) }}
    @if ($mail)
        · {{ $mail['ok'] ? __('E-mail last sent :time', ['time' => \Carbon\Carbon::parse($mail['at'])->timezone(config('market.timezone'))->format('d M, H:i')]) : __('E-mail failed :time', ['time' => \Carbon\Carbon::parse($mail['at'])->timezone(config('market.timezone'))->format('d M, H:i')]) }}
    @endif
</div>
@if (session('status'))<div class="flash">{{ session('status') }}</div>@endif
@if (session('error'))<div class="block-error">⚠ {{ session('error') }}</div>@endif
<div class="notice slim" role="note"><span class="pop" tabindex="0">ⓘ <strong>{{ __('Today\'s data, not a forecast.') }}</strong> <i class="pop-i">▸</i><template class="pop-body"><p>{{ __('Nobody can know which stocks will rise or fall tomorrow. This page shows what happened today; it gives no buy/sell advice and places no orders.') }}</p></template></span></div>

<div id="blocks">
<div class="grid">
    @php $sm = $summary; @endphp
    <section class="card span-12" id="summary">
        <div class="card-head">
            <div>
                <h2 class="card-title">{{ __('At a glance for :date', ['date' => $sm['next_day']->translatedFormat('D, d M Y')]) }}</h2>
                <div class="card-sub">
                    {{ __('Next trading day') }}
                    @if ($sm['holidays_between'] > 0) · {{ __(':n non-trading day(s) before it', ['n' => $sm['holidays_between']]) }} @endif
                    · {{ __('from the latest stored data below') }}
                </div>
            </div>
        </div>
        <div class="card-body">
            @php
                $tile = fn ($label, $value, $chg = null, $sub = null) => compact('label', 'value', 'chg', 'sub');
                $tiles = array_filter([
                    $sm['nifty'] ? $tile('NIFTY 50', Fmt::num($sm['nifty']['last']), Fmt::chg($sm['nifty']['change'], $sm['nifty']['change_pct'])) : null,
                    $sm['banknifty'] ? $tile('Bank NIFTY', Fmt::num($sm['banknifty']['last']), Fmt::chg($sm['banknifty']['change'], $sm['banknifty']['change_pct'])) : null,
                    $sm['gift'] ? $tile('GIFT Nifty', Fmt::num($sm['gift']['last']), Fmt::chg($sm['gift']['change'] ?? null, $sm['gift']['change_pct'] ?? null),
                        $sm['gift_vs_nifty'] !== null ? Fmt::signed($sm['gift_vs_nifty'], 1).' '.__('vs NIFTY') : null) : null,
                    $sm['vix'] ? $tile('India VIX', Fmt::num($sm['vix']['last']), Fmt::chg($sm['vix']['change'] ?? null, $sm['vix']['change_pct'] ?? null)) : null,
                    $sm['fii'] !== null ? $tile('FII / FPI net', '₹ '.Fmt::num($sm['fii']).' Cr', Fmt::chg(null, null), $sm['fii_date']) : null,
                    $sm['dii'] !== null ? $tile('DII net', '₹ '.Fmt::num($sm['dii']).' Cr', null, $sm['fii_date']) : null,
                    $sm['breadth'] ? $tile(__('NSE advances / declines'), $sm['breadth']['advances'].' / '.$sm['breadth']['declines'], null,
                        'A/D '.($sm['breadth']['declines'] ? number_format($sm['breadth']['advances'] / $sm['breadth']['declines'], 2) : '—')) : null,
                    isset($sm['sp500']['price']) ? $tile('S&P 500', Fmt::num($sm['sp500']['price']), Fmt::chg($sm['sp500']['change'] ?? null, $sm['sp500']['change_pct'] ?? null)) : null,
                    isset($sm['nasdaq']['price']) ? $tile('Nasdaq', Fmt::num($sm['nasdaq']['price']), Fmt::chg($sm['nasdaq']['change'] ?? null, $sm['nasdaq']['change_pct'] ?? null)) : null,
                    isset($sm['brent']['price']) ? $tile('Brent ($)', Fmt::num($sm['brent']['price']), Fmt::chg($sm['brent']['change'] ?? null, $sm['brent']['change_pct'] ?? null)) : null,
                    isset($sm['usdinr']['price']) ? $tile('USD / INR', Fmt::num($sm['usdinr']['price']), Fmt::chg($sm['usdinr']['change'] ?? null, $sm['usdinr']['change_pct'] ?? null)) : null,
                ]);
            @endphp
            <div class="glance">
                @foreach ($tiles as $t)
                    <div class="glance-tile">
                        <div class="k">{{ $t['label'] }}</div>
                        <div class="v {{ str_contains($t['label'], 'net') ? ((float) str_replace(['₹', ',', ' Cr'], '', $t['value']) < 0 ? 'chg down' : 'chg up') : '' }}">{{ $t['value'] }}</div>
                        @if ($t['chg'] && trim(strip_tags((string) $t['chg'])) !== '' && trim(strip_tags((string) $t['chg'])) !== '—')<div class="c">{!! $t['chg'] !!}</div>@endif
                        @if ($t['sub'])<div class="s">{{ $t['sub'] }}</div>@endif
                    </div>
                @endforeach
            </div>
            <div class="table-wrap">
            <table class="data compact">
                <thead><tr><th>{{ __('Options') }}</th><th>{{ __('Expiry') }}</th><th class="n">PCR (OI)</th><th class="n">Max pain</th><th class="n">{{ __('Max call OI') }}</th><th class="n">{{ __('Max put OI') }}</th></tr></thead>
                <tbody>
                @foreach ($sm['chains'] as $sym => $c)
                    <tr><td><strong>{{ $sym }}</strong></td>
                    @if ($c)
                        <td>{{ $c['expiry'] }}</td><td class="n">{{ Fmt::num($c['pcr'], 3) }}</td><td class="n">{{ Fmt::num($c['max_pain'], 0) }}</td><td class="n">{{ Fmt::num($c['max_call'], 0) }}</td><td class="n">{{ Fmt::num($c['max_put'], 0) }}</td>
                    @else
                        <td colspan="5" class="muted">{{ __('No stored data yet') }}</td>
                    @endif
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
            @if ($sm['events_next_day'])
                <p style="margin:10px 0 0;font-size:13px"><strong>{{ __('Board meetings / results on :date:', ['date' => $sm['next_day']->format('d M')]) }}</strong> {{ implode(', ', $sm['events_next_day']) }}</p>
            @endif
        </div>
    </section>
</div>

@php
    $secs = ['stocks' => __('Top movers'), 'fo' => __('Futures & options'), 'indices' => __('Indices & breadth'), 'global' => __('Global cues & money flow'), 'events' => __('Events, deals & news')];
@endphp
<div class="lang-switch sec-tabs" role="tablist" aria-label="{{ __('Sections') }}">
    @foreach ($secs as $k => $label)
        <button type="button" role="tab" data-sec="{{ $k }}" @class(['active' => $loop->first]) aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ $label }}</button>
    @endforeach
</div>

<div class="grid sec" data-sec="stocks">
    @include('partials.card', ['block' => $blocks['movers']])
</div>
<div class="grid sec" data-sec="fo" hidden>
    @include('partials.card', ['block' => $blocks['oi_buildup']])
    @include('partials.card', ['block' => $blocks['option_chain_nifty']])
    @include('partials.card', ['block' => $blocks['option_chain_banknifty']])
</div>
<div class="grid sec" data-sec="indices" hidden>
    @include('partials.card', ['block' => $blocks['indices']])
    @include('partials.card', ['block' => $blocks['activity']])
</div>
<div class="grid sec" data-sec="global" hidden>
    @foreach (['gift_nifty', 'india_vix', 'us_markets', 'asia_markets', 'fii_dii', 'futures_premium', 'commodities_fx'] as $k)
        @include('partials.card', ['block' => $blocks[$k]])
    @endforeach
</div>
<div class="grid sec" data-sec="events" hidden>
    @include('partials.card', ['block' => $blocks['events']])
    @include('partials.card', ['block' => $blocks['deals']])

    <section class="card span-12" id="news-stocks">
        <div class="card-head">
            <div>
                <h2 class="card-title">{{ __('Stocks in the news') }}</h2>
                <div class="card-sub">{{ __('Companies named in market headlines in the last :h hours', ['h' => config('market.watch.news_hours')]) }}</div>
            </div>
            <div class="card-meta"><a class="btn btn-sm" href="{{ route('news.index') }}">{{ __('All news') }} →</a></div>
        </div>
        <div class="card-body">
            @forelse ($newsStocks as $s)
                <div class="ns-row">
                    <div class="ns-sym">
                        <strong>{{ $s['symbol'] }}</strong>
                        @if ($s['change_pct'] !== null)<div>{!! Fmt::chg(null, $s['change_pct']) !!} <span class="muted">{{ __('today') }}</span></div>@endif
                        <div class="muted">{{ trans_choice(':count headline|:count headlines', $s['count'], ['count' => $s['count']]) }}</div>
                    </div>
                    <ul class="ns-list">
                        @foreach ($s['items'] as $n)
                            <li><a href="{{ $n->link }}" target="_blank" rel="noopener noreferrer">{{ $n->displayTitle() }}</a> <span class="muted">· {{ $n->source }} · {{ $n->published_at->diffForHumans() }}</span></li>
                        @endforeach
                    </ul>
                </div>
            @empty
                <div class="empty"><strong>{{ __('No stocks found in recent news') }}</strong>{{ __('News is fetched every :min minutes.', ['min' => config('market.news.refresh_minutes')]) }}</div>
            @endforelse
        </div>
    </section>
</div>
</div>
@endsection

@push('scripts')
@include('partials.block-refresh')
<script>
    // One section at a time; the last one picked is remembered.
    (function () {
        var tabs = document.querySelectorAll('.sec-tabs [data-sec]');
        function show(k) {
            tabs.forEach(function (t) { t.classList.toggle('active', t.dataset.sec === k); t.setAttribute('aria-selected', t.dataset.sec === k ? 'true' : 'false'); });
            document.querySelectorAll('.grid.sec').forEach(function (g) { g.hidden = g.dataset.sec !== k; });
            localStorage.setItem('watchSection', k);
        }
        tabs.forEach(function (t) { t.addEventListener('click', function () { show(t.dataset.sec); }); });
        var last = localStorage.getItem('watchSection');
        if (last && document.querySelector('.grid.sec[data-sec="' + last + '"]')) show(last);
    })();
</script>
@endpush
