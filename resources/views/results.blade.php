@extends('layouts.app')
@section('title', __('Results'))
@section('content')
@use('App\Support\Fmt')
@php
    $periods = ['1w' => __('1 week'), '2w' => __('2 weeks'), '4w' => __('4 weeks'), '3m' => __('3 months'), '6m' => __('6 months'), '1y' => __('1 year')];
    $pc = fn ($v, $dec = 2) => $v === null ? '<span class="muted">—</span>' : Fmt::chg(null, $v, $dec);
    $why = fn (array $w, string $kind = '') => \App\Support\Why::text($w);
    $kinds = ['stock_up' => __('Strength (long buildup)'), 'stock_down' => __('Weakness (short buildup)')];
    $short = fn (\App\Models\WatchPick $p) => \App\Support\Why::short($p);
    $dirOf = fn ($p) => match ($p->kind) { 'stock_up' => 'up', 'stock_down' => 'down', default => 'range' };
@endphp

<div class="page-head">
    <div>
        <h1>{{ __('Results: what turned out right') }}</h1>
        <p>{{ __('Each reading checked at :time next trading day.', ['time' => config('market.outlook.check_at')]) }}
            <span class="pop info-i" tabindex="0" aria-label="{{ __('How results are counted') }}">ⓘ<template class="pop-body"><p>{{ __('"Strength" counts as right if the stock was higher at :time next day; "weakness" if it was lower; an index range if the index was inside it. Returns are the move in the expected direction, before brokerage, taxes and slippage. Past results do not promise future ones.', ['time' => config('market.outlook.check_at')]) }}</p></template></span>
        </p>
    </div>
    <div class="tools">
        <div class="lang-switch" role="tablist" aria-label="{{ __('Period') }}">
            @foreach ($periods as $k => $label)
                <a href="{{ route('results', ['period' => $k]) }}" @class(['active' => $period === $k])>{{ $label }}</a>
            @endforeach
        </div>
    </div>
</div>
@if ($live)
    @include('partials.live-picks', ['live' => $live])
    @include('partials.live-picks-js')
@endif

@if ($summary['days'] === 0)
    <section class="card"><div class="card-body"><div class="empty">
        <strong>{{ __('No results yet') }}</strong>
        {{ __('Lists are saved every trading day after the close and checked at :time the next trading day. The first results appear after the first full cycle.', ['time' => config('market.outlook.check_at')]) }}
    </div></div></section>
@else
@php
    $up = $summary['stock_up']; $dn = $summary['stock_down'];
    $money = ($up['sum'] ?? 0) * 100 + ($dn['sum'] ?? 0) * 100;
    $tiles = [
        [__('Strength right'), $up['pct'], $up['hits'].'/'.$up['total']],
        [__('Weakness right'), $dn['pct'], $dn['hits'].'/'.$dn['total']],
    ];
    foreach ($summary['index'] as $sym => $s) {
        $tiles[] = [__(':sym inside range', ['sym' => $sym]), $s['pct'], $s['in_range'].'/'.$s['total']];
    }
@endphp
<div class="kpi-row">
    @foreach ($tiles as [$label, $pct, $frac])
        <div class="kpi">
            <div class="k">{{ $label }}</div>
            <div class="v">{{ $pct === null ? '—' : $pct.'%' }} <small>{{ $frac }}</small></div>
            <div class="meter thin" aria-hidden="true"><span style="width:{{ $pct ?? 0 }}%"></span><i class="half"></i></div>
        </div>
    @endforeach
    <div class="kpi">
        <div class="k">{{ __('Stocks total') }}</div>
        <div class="v"><span class="chg {{ $money >= 0 ? 'up' : 'down' }}">{{ Fmt::signed($money, 0) }}</span></div>
        <div class="s">{{ __('₹ on ₹10,000 per reading, before costs') }}</div>
    </div>
</div>

@include('partials.results-charts', ['charts' => $charts])

<details class="card more-box">
    <summary>{{ __('Detailed numbers') }} <span class="muted">· {{ __('open vs :time vs close, vs NIFTY, best / worst, support / resistance', ['time' => config('market.outlook.check_at')]) }}</span></summary>
    <div class="grid" style="padding:0 14px 14px">
    @foreach ($kinds as $k => $title)
        @php $s = $summary[$k]; @endphp
        <section class="card span-6">
            <div class="card-head"><div><h2 class="card-title">{{ $title }}</h2>
                <div class="card-sub">{{ __(':n readings over :d days', ['n' => $s['total'], 'd' => $summary['days']]) }}</div></div>
            </div>
            <div class="card-body">
                @if ($s['total'])
                <div class="table-wrap">
                <table class="data compact">
                    <tbody>
                        <tr><td class="muted">{{ __('Average move') }}</td><td class="n">{!! $pc($s['avg']) !!}</td><td class="muted">{{ __('Average win / loss') }}</td><td class="n">{!! $pc($s['avg_win']) !!} / {!! $pc($s['avg_loss']) !!}</td></tr>
                    </tbody>
                </table>
                <table class="data compact" style="margin-top:6px">
                    <thead><tr><th>{{ __('Average move') }}</th><th class="n">{{ __('Next open') }}</th><th class="n">{{ config('market.outlook.check_at') }}</th><th class="n">{{ __('Next close') }}</th><th class="n">{{ __('vs NIFTY') }}</th></tr></thead>
                    <tbody><tr><td></td><td class="n">{!! $pc($s['at_open']) !!}</td><td class="n">{!! $pc($s['at_check']) !!}</td><td class="n">{!! $pc($s['at_close']) !!}</td><td class="n">{!! $pc($s['vs_nifty']) !!}</td></tr></tbody>
                </table>
                <table class="data compact" style="margin-top:6px">
                    <thead><tr><th>{{ __('Where it closed on the pick day') }}</th><th class="n">{{ __('Readings') }}</th><th class="n">{{ __('Right') }}</th><th class="n">{{ __('Average move') }}</th></tr></thead>
                    <tbody>
                        <tr><td>{{ $k === 'stock_up' ? __('near day high') : __('near day low') }}</td><td class="n">{{ $s['near_extreme']['total'] }}</td><td class="n">{{ $s['near_extreme']['pct'] !== null ? $s['near_extreme']['pct'].'%' : '—' }}</td><td class="n">{!! $pc($s['near_extreme']['avg']) !!}</td></tr>
                        <tr><td>{{ __('others') }}</td><td class="n">{{ $s['others']['total'] }}</td><td class="n">{{ $s['others']['pct'] !== null ? $s['others']['pct'].'%' : '—' }}</td><td class="n">{!! $pc($s['others']['avg']) !!}</td></tr>
                    </tbody>
                </table>
                </div>
                <p class="muted" style="font-size:12.5px;margin:8px 0 0">
                    @if ($s['best']){{ __('Best: :s on :d (:v)', ['s' => $s['best']['symbol'], 'd' => $s['best']['date']->format('d M'), 'v' => Fmt::signed($s['best']['edge'], 2, '%')]) }}@endif
                    @if ($s['worst']) · {{ __('Worst: :s on :d (:v)', ['s' => $s['worst']['symbol'], 'd' => $s['worst']['date']->format('d M'), 'v' => Fmt::signed($s['worst']['edge'], 2, '%')]) }}@endif
                </p>
                @else
                    <div class="empty">{{ __('No readings in this period.') }}</div>
                @endif
            </div>
        </section>
    @endforeach
    @foreach ($summary['index'] as $sym => $s)
        <section class="card span-6">
            <div class="card-head"><div><h2 class="card-title">{{ __(':sym likely range', ['sym' => $sym]) }}</h2>
                <div class="card-sub">{{ __(':n days checked', ['n' => $s['total']]) }}</div></div></div>
            <div class="card-body">
                <table class="data compact"><tbody>
                    <tr><td>{{ __('Inside the range') }}</td><td class="n">{{ $s['in_range'] }} / {{ $s['total'] }}</td><td class="muted">{{ __('expected about 2 in 3') }}</td></tr>
                    <tr><td>{{ __('Support held') }}</td><td class="n">{{ $s['support_held'] }} / {{ $s['support_total'] }}</td><td></td></tr>
                    <tr><td>{{ __('Resistance held') }}</td><td class="n">{{ $s['resistance_held'] }} / {{ $s['resistance_total'] }}</td><td></td></tr>
                    <tr><td>{{ __('Above / below range') }}</td><td class="n">{{ $s['above'] }} / {{ $s['below'] }}</td><td></td></tr>
                </tbody></table>
            </div>
        </section>
    @endforeach
    </div>
</details>

<h2 class="section-h" style="margin:18px 0 8px">{{ __('Day by day') }} <span class="muted" style="font-weight:400;font-size:12.5px">· {{ __('tap a day to open it; hover or tap a name (▸) for its chart, prices and reasons') }}</span></h2>
@foreach ($byDate as $date => $rows)
    @php
        $d = \Carbon\Carbon::parse($date); $next = $rows->first()->next_date;
        $groups = ['index_range' => $rows->where('kind', 'index_range'), 'stock_up' => $rows->where('kind', 'stock_up'), 'stock_down' => $rows->where('kind', 'stock_down')];
    @endphp
    <details class="card day-card" @if ($loop->first && $byDate->currentPage() === 1) open @endif>
        <summary class="day-sum">
            <span class="day-t">{{ $d->translatedFormat('D, d M') }} → {{ $next ? $next->translatedFormat('D, d M') : '—' }}</span>
            <span class="day-dots" aria-hidden="true">@foreach ($groups as $set)@foreach ($set as $p)<i class="{{ $p->outcome }}"></i>@endforeach<b></b>@endforeach</span>
            <span class="badge">{{ __(':h of :t right', ['h' => $rows->where('outcome', 'hit')->count(), 't' => $rows->count()]) }}</span>
        </summary>
        <div class="card-body day-cols">
        @foreach ($groups as $kind => $set)
            @continue($set->isEmpty())
            <div class="day-col">
                <div class="day-col-h">{{ $kind === 'index_range' ? __('Index range') : ($kind === 'stock_up' ? __('Strength ▲') : __('Weakness ▼')) }} <span class="muted">{{ $set->where('outcome', 'hit')->count() }}/{{ $set->count() }}</span></div>
                <table class="data compact day-tbl"><tbody>
                @foreach ($set as $p)
                    <tr>
                        <td style="width:26px"><span class="res-mark {{ $p->outcome }}" title="{{ $p->outcome === 'hit' ? __('right') : __('wrong') }}">{{ $p->outcome === 'hit' ? '✓' : '✗' }}</span></td>
                        <td>
                            <span class="pop sym" tabindex="0" role="button" aria-haspopup="dialog"
                                  data-pop-title="{{ $p->symbol }} · {{ $kind === 'index_range' ? __('Index range') : ($kind === 'stock_up' ? __('Strength') : __('Weakness')) }}"
                                  data-spark-date="{{ $p->next_date?->toDateString() }}" data-spark-symbol="{{ $p->symbol }}" data-spark-ref="{{ $p->ref_price }}" data-spark-dir="{{ $dirOf($p) }}"
                                  @if ($kind === 'index_range') data-spark-lo="{{ $p->meta['day_low'] ?? '' }}" data-spark-hi="{{ $p->meta['day_high'] ?? '' }}" @endif
                            >{{ $p->symbol }} <i class="pop-i">▸</i><template class="pop-body">
                                <ul class="why-list">@foreach ($p->why ?? [] as $w)<li>{{ $why($w, $p->kind) }}</li>@endforeach</ul>
                                <table class="pop-tbl"><tbody>
                                    @if ($kind === 'index_range')<tr><td>{{ __('Likely range') }}</td><td>{{ Fmt::num($p->meta['day_low'] ?? null, 0) }} – {{ Fmt::num($p->meta['day_high'] ?? null, 0) }}</td></tr>
                                    @else<tr><td>{{ __('OI change on pick day') }}</td><td>{{ Fmt::signed($p->meta['oi_change_pct'] ?? null, 1, '%') }}</td></tr>@endif
                                    <tr><td>{{ __('Pick-day close') }}</td><td>{{ Fmt::num($p->ref_price) }}</td></tr>
                                    <tr><td>{{ __('Next open') }}</td><td>{{ Fmt::num($p->next_open) }}</td></tr>
                                    <tr><td>{{ __('Day high / low') }}</td><td>{{ Fmt::num($p->next_high) }} / {{ Fmt::num($p->next_low) }}</td></tr>
                                    <tr><td>{{ __('At :time', ['time' => $p->price_time ?: config('market.outlook.check_at')]) }}</td><td><b>{{ Fmt::num($p->next_price) }}</b> ({{ Fmt::signed($p->next_change_pct, 2, '%') }})</td></tr>
                                    <tr><td>{{ __('Next close') }}</td><td>{{ Fmt::num($p->next_close) }}</td></tr>
                                    @if ($p->nifty_change_pct !== null)<tr><td>NIFTY</td><td>{{ Fmt::signed($p->nifty_change_pct, 2, '%') }}</td></tr>@endif
                                </tbody></table>
                            </template></span>
                        </td>
                        <td class="n" style="width:64px">{!! Fmt::chg(null, $p->next_change_pct) !!}</td>
                        <td class="muted why-short">{{ $short($p) }}</td>
                    </tr>
                @endforeach
                </tbody></table>
            </div>
        @endforeach
        </div>
    </details>
@endforeach
@if ($byDate->hasPages())
    <div class="pagination">
        @if ($byDate->previousPageUrl())<a class="btn btn-sm" href="{{ $byDate->previousPageUrl() }}">← {{ __('Newer') }}</a>@endif
        <span class="muted" style="align-self:center">{{ $byDate->currentPage() }} / {{ $byDate->lastPage() }}</span>
        @if ($byDate->nextPageUrl())<a class="btn btn-sm" href="{{ $byDate->nextPageUrl() }}">{{ __('Older') }} →</a>@endif
    </div>
@endif
@endif
@endsection
