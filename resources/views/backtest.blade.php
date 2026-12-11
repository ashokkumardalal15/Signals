@extends('layouts.app')
@section('title', 'Backtest')
@section('content')
@use('App\Support\Fmt')
<div class="page-head">
    <div>
        <h1>{{ __('Signals vs next-day NIFTY') }}</h1>
        <p>{{ __('Raw signal values at :times IST next to the next trading day\'s NIFTY 50 open and close change. Built only from stored snapshots - no scoring.', ['times' => implode(' / ', $times)]) }}</p>
    </div>
</div>

<section class="card">
    <div class="card-head">
        <div>
            <h2 class="card-title">{{ __('Last :count days', ['count' => config('market.backtest.days')]) }}</h2>
            <div class="card-sub">{{ __('Signal = latest snapshot at or up to :min min before each time. Next-day open/close change is vs that day\'s previous close (NSE).', ['min' => config('market.backtest.window_minutes')]) }}</div>
        </div>
        <div class="card-meta">{{ __(':count dates', ['count' => count($rows)]) }}</div>
    </div>
    <div class="table-wrap">
        <table class="data">
            <thead>
                <tr>
                    <th rowspan="2">Date</th>
                    @foreach ($times as $t)
                        <th colspan="{{ count($columns) }}" style="text-align:center;border-left:1px solid var(--border)">{{ __('At :time', ['time' => $t]) }}</th>
                    @endforeach
                    <th colspan="3" style="text-align:center;border-left:1px solid var(--border)">{{ __('Next trading day · NIFTY 50') }}</th>
                </tr>
                <tr>
                    @foreach ($times as $t)
                        @foreach ($columns as $i => $c)
                            <th class="n" @if ($i === 0) style="border-left:1px solid var(--border)" @endif>{{ __($labels[$c] ?? $c) }}</th>
                        @endforeach
                    @endforeach
                    <th style="border-left:1px solid var(--border)">{{ __('Date') }}</th><th class="n">Open chg</th><th class="n">Close chg</th>
                </tr>
            </thead>
            <tbody>
            @forelse ($rows as $r)
                <tr>
                    <td><strong>{{ \Carbon\Carbon::parse($r['date'])->format('d M Y, D') }}</strong></td>
                    @foreach ($times as $t)
                        @foreach ($columns as $i => $c)
                            @php $v = $r['signals'][$t][$c] ?? null; @endphp
                            <td class="n" @if ($i === 0) style="border-left:1px solid var(--border)" title="snapshot {{ $r['signals'][$t.'_at'] ?? '—' }}" @endif>{{ $v === null ? '—' : Fmt::num($v, in_array($c, ['nifty_max_call_oi', 'nifty_max_put_oi']) ? 0 : 2) }}</td>
                        @endforeach
                    @endforeach
                    @if ($r['next'])
                        <td style="border-left:1px solid var(--border)">{{ \Carbon\Carbon::parse($r['next_date'])->format('d M') }}</td>
                        <td class="n" title="Open {{ Fmt::num($r['next']['open']) }} vs prev close {{ Fmt::num($r['next']['prev_close']) }}">{!! Fmt::chg(null, $r['next']['open_change_pct']) !!}</td>
                        <td class="n" title="Last {{ Fmt::num($r['next']['close']) }} at {{ $r['next']['close_at'] }}">{!! Fmt::chg(null, $r['next']['close_change_pct']) !!}</td>
                    @else
                        <td colspan="3" class="muted" style="border-left:1px solid var(--border)">{{ __('Pending next session') }}</td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ 1 + count($times) * count($columns) + 3 }}"><div class="empty"><strong>{{ __('No history yet') }}</strong>{{ __('Rows appear once the scheduler has stored snapshots around :times on trading days.', ['times' => implode(' / ', $times)]) }}</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
