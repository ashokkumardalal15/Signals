@extends('layouts.app')
@section('title', __('Next day'))
@section('content')
@use('App\Support\Fmt')
@use('App\MarketData\Outlook')
@php
    $o = $outlook;
    $rec = $o['record'];
    $sm = $summary;
    $recLine = function (array $r, string $what) {
        if (($r['days'] ?? 0) < 5) {
            return __('Track record: building up (:n days so far).', ['n' => $r['days'] ?? 0]);
        }

        return __('Track record (last :d days): :pct% :what (:h of :t), average next-day move :avg%.', [
            'd' => $r['days'], 'pct' => $r['pct'], 'what' => $what, 'h' => $r['hits'], 't' => $r['total'], 'avg' => Fmt::signed($r['avg_next'], 2),
        ]);
    };
    $posLabel = fn ($p) => $p === null ? null : ($p >= 0.75 ? __('near day high') : ($p <= 0.25 ? __('near day low') : __('mid-range')));
@endphp

<div class="page-head">
    <div>
        <h1>{{ __('Tomorrow: what to expect') }}</h1>
        <p>{{ __('For :date · from today\'s F&O and option-chain data', ['date' => $sm['next_day']->translatedFormat('D, d M')]) }}@if ($o['as_of']) · {{ __('NSE data :time', ['time' => $o['as_of']]) }}@endif</p>
    </div>
    <div class="tools">
        <div class="lang-switch" role="tablist">
            <a href="{{ route('watch') }}" class="active" aria-current="page">{{ __('Short view') }}</a>
            <a href="{{ route('watch', ['view' => 'full']) }}">{{ __('Full details') }}</a>
        </div>
        <form method="POST" action="{{ route('watch.mail') }}">@csrf<button class="btn" type="submit" title="{{ __('Daily e-mail Mon–Fri at :time IST', ['time' => config('market.mail.at')]) }}">✉ {{ __('E-mail now') }}</button></form>
    </div>
</div>
@if (session('status'))<div class="flash">{{ session('status') }}</div>@endif
@if (session('error'))<div class="block-error">⚠ {{ session('error') }}</div>@endif

<div class="notice slim" role="note"><span class="pop" tabindex="0">ⓘ <strong>{{ __('Expectation, not a guarantee.') }}</strong> <i class="pop-i">▸</i><template class="pop-body"><p>{{ __('These are readings of today\'s data that traders commonly use. They are often wrong; check the track record under each list. No buy/sell advice, no orders.') }}</p></template></span></div>

@if ($live)
    @include('partials.live-picks', ['live' => $live])
    @include('partials.live-picks-js')
@endif

{{-- ------------------------------------------------------------ indices --}}
<div class="grid">
@foreach ($o['indices'] as $sym => $i)
    <section class="card span-6 outlook">
        @if (! $i)
            <div class="card-head"><h2 class="card-title">{{ $sym }}</h2></div>
            <div class="card-body"><div class="empty"><strong>{{ __('No stored data yet') }}</strong>{{ __('Open Full details once to fetch the option chain.') }}</div></div>
        @else
            @php
                $pts = array_filter([$i['day_low'], $i['day_high'], $i['support'], $i['resistance'], $i['max_pain'], $i['spot']], fn ($v) => $v !== null);
                $lo = min($pts); $hi = max($pts); $pad = ($hi - $lo) * 0.08 ?: 50; $lo -= $pad; $hi += $pad;
                $x = fn ($v) => round(($v - $lo) / ($hi - $lo) * 100, 2);
                $ir = $rec['index_range'][$sym] ?? ['total' => 0, 'hits' => 0];
            @endphp
            <div class="card-head">
                <div>
                    <h2 class="card-title"><span class="pop sym" tabindex="0" role="button" data-pop-title="{{ $sym }}" data-spark-date="{{ $dataDate }}" data-spark-symbol="{{ $sym }}">{{ $sym }} <i class="pop-i">▸</i></span></h2>
                    <div class="card-sub">{{ __('Spot :spot · expiry :exp', ['spot' => Fmt::num($i['spot']), 'exp' => $i['expiry']]) }}</div>
                </div>
                @if ($i['pcr'] !== null)
                    <span class="badge {{ $i['tone'] === 'put_heavy' ? 'live' : ($i['tone'] === 'call_heavy' ? 'down' : '') }}">PCR {{ Fmt::num($i['pcr'], 2) }}</span>
                @endif
            </div>
            <div class="card-body">
                @if ($i['day_low'] !== null)
                    <div class="exp-range">
                        <div class="k">{{ __('Likely range tomorrow') }}</div>
                        <div class="v">{{ Fmt::num($i['day_low'], 0) }} – {{ Fmt::num($i['day_high'], 0) }}</div>
                        <div class="s">{{ __('± :pts points · from option implied volatility :iv% · about 2 in 3 days close inside this range', ['pts' => Fmt::num($i['day_move'], 0), 'iv' => Fmt::num($i['iv'], 1)]) }}</div>
                    </div>
                    <div class="lvl-bar" role="img" aria-label="{{ __('Support :s, resistance :r, spot :p', ['s' => $i['support'], 'r' => $i['resistance'], 'p' => $i['spot']]) }}">
                        <span class="band" style="left:{{ $x($i['day_low']) }}%;width:{{ $x($i['day_high']) - $x($i['day_low']) }}%"></span>
                        @if ($i['support'])<span class="mk sup" style="left:{{ $x($i['support']) }}%"><i></i><b>{{ __('Support') }} {{ Fmt::num($i['support'], 0) }}</b></span>@endif
                        @if ($i['resistance'])<span class="mk res" style="left:{{ $x($i['resistance']) }}%"><i></i><b>{{ __('Resistance') }} {{ Fmt::num($i['resistance'], 0) }}</b></span>@endif
                        @if ($i['max_pain'])<span class="mk pain" style="left:{{ $x($i['max_pain']) }}%"><i></i></span>@endif
                        <span class="mk spot" style="left:{{ $x($i['spot']) }}%"><i></i></span>
                    </div>
                    <div class="lvl-legend"><span><i class="spot"></i>{{ __('Spot') }}</span><span><i class="sup"></i>{{ __('Support (most put OI)') }}</span><span><i class="res"></i>{{ __('Resistance (most call OI)') }}</span><span><i class="pain"></i>Max pain {{ Fmt::num($i['max_pain'], 0) }}</span></div>
                @endif

                <div class="kv" style="margin-top:12px">
                    <div><div class="k">{{ __('Support') }}</div><div class="v chg up">{{ Fmt::num($i['support'], 0) }}</div></div>
                    <div><div class="k">{{ __('Resistance') }}</div><div class="v chg down">{{ Fmt::num($i['resistance'], 0) }}</div></div>
                    <div><div class="k">{{ __('Range till expiry') }}</div><div class="v">@if ($i['straddle']){{ Fmt::num($i['expiry_low'], 0) }} – {{ Fmt::num($i['expiry_high'], 0) }}@else — @endif</div></div>
                </div>

                <details class="umeed">
                    <summary class="umeed-h">{{ __('What it suggests') }}</summary>
                    <ul>
                        @if ($i['day_low'] !== null)
                            <li>{{ __('Options are pricing :sym mostly between :lo and :hi tomorrow.', ['sym' => $sym, 'lo' => Fmt::num($i['day_low'], 0), 'hi' => Fmt::num($i['day_high'], 0)]) }}</li>
                        @endif
                        @if ($i['support'] && $i['resistance'])
                            <li>{{ __('Option writers are defending :s below (puts) and :r above (calls). A close outside these levels often brings a faster move in that direction.', ['s' => Fmt::num($i['support'], 0), 'r' => Fmt::num($i['resistance'], 0)]) }}</li>
                        @endif
                        @if ($i['tone'] === 'put_heavy')
                            <li>{{ __('PCR :pcr: more puts written than calls. Traders usually read this as support below / a mildly positive tone.', ['pcr' => Fmt::num($i['pcr'], 2)]) }}</li>
                        @elseif ($i['tone'] === 'call_heavy')
                            <li>{{ __('PCR :pcr: more calls written than puts. Traders usually read this as pressure above / a mildly negative tone.', ['pcr' => Fmt::num($i['pcr'], 2)]) }}</li>
                        @elseif ($i['tone'])
                            <li>{{ __('PCR :pcr: puts and calls are balanced; no clear tone.', ['pcr' => Fmt::num($i['pcr'], 2)]) }}</li>
                        @endif
                        @if ($i['oi_added'] === 'puts')
                            <li>{{ __('Today more put OI was added (:p) than call OI (:c); the biggest new put position is at :k.', ['p' => Fmt::lakh($i['put_oi_add']), 'c' => Fmt::lakh($i['call_oi_add']), 'k' => Fmt::num($i['new_put_wall'], 0)]) }}</li>
                        @elseif ($i['oi_added'] === 'calls')
                            <li>{{ __('Today more call OI was added (:c) than put OI (:p); the biggest new call position is at :k.', ['p' => Fmt::lakh($i['put_oi_add']), 'c' => Fmt::lakh($i['call_oi_add']), 'k' => Fmt::num($i['new_call_wall'], 0)]) }}</li>
                        @endif
                        @if ($i['max_pain'])
                            <li>{{ __('Max pain :mp: near expiry, prices often drift towards it, but not reliably.', ['mp' => Fmt::num($i['max_pain'], 0)]) }}</li>
                        @endif
                    </ul>
                </details>
                <div class="record">
                    @if ($ir['total'] >= 5)
                        {{ __('Track record: inside the likely range at 3 pm on :h of :t days.', ['h' => $ir['hits'], 't' => $ir['total']]) }}
                    @else
                        {{ __('Track record: building up (:n days so far).', ['n' => $ir['total']]) }}
                    @endif
                </div>
            </div>
        @endif
    </section>
@endforeach

{{-- ------------------------------------------------------------- stocks --}}
@foreach (['up' => ['stock_up', __('Stocks showing strength (long buildup)'), __('Price up and open interest up today: new buyers are building positions. Traders often read this as strength that can carry into the next day.'), __('were higher at 3 pm next day')],
          'down' => ['stock_down', __('Stocks showing weakness (short buildup)'), __('Price down and open interest up today: new sellers are building positions. Traders often read this as pressure that can carry into the next day.'), __('were lower at 3 pm next day')]] as $list => [$kind, $title, $meaning, $what])
    <section class="card span-6 outlook">
        <div class="card-head">
            <div>
                <h2 class="card-title">{{ $title }}</h2>
                <div class="card-sub">{{ __('F&O stocks · price :p%+ and OI :oi%+ today · strongest OI change first', ['p' => $list === 'up' ? '+'.Outlook::MIN_PRICE_PCT : '-'.Outlook::MIN_PRICE_PCT, 'oi' => '+'.Outlook::MIN_OI_PCT]) }}</div>
            </div>
            <span class="badge {{ $list === 'up' ? 'live' : 'down' }}">{{ count($o[$list]) }}</span>
        </div>
        <div class="card-body">
            <div class="table-wrap">
            <table class="data compact">
                <thead><tr><th>#</th><th>{{ __('Stock') }}</th><th class="n">{{ __('Price') }}</th><th class="n">{{ __('Today') }}</th><th class="n">OI</th><th>{{ __('Close') }}</th></tr></thead>
                <tbody>
                @forelse ($o[$list] as $n => $r)
                    <tr>
                        <td class="muted">{{ $n + 1 }}</td>
                        <td><span class="pop sym" tabindex="0" role="button" data-pop-title="{{ $r['symbol'] }}" data-spark-date="{{ $dataDate }}" data-spark-symbol="{{ $r['symbol'] }}">{{ $r['symbol'] }} <i class="pop-i">▸</i></span></td>
                        <td class="n">{{ Fmt::num($r['price']) }}</td>
                        <td class="n">{!! Fmt::chg(null, $r['change_pct']) !!}</td>
                        <td class="n">{{ Fmt::signed($r['oi_change_pct'], 1, '%') }}</td>
                        <td class="muted">{{ $posLabel($r['range_pos']) ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted">{{ __('No stock met the rule today.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
            </div>
            <details class="umeed">
                <summary class="umeed-h">{{ __('What it suggests') }}</summary>
                <p>{{ $meaning }}</p>
            </details>
            <div class="record">{{ $recLine($rec[$kind], $what) }}</div>
        </div>
    </section>
@endforeach
</div>

<p class="muted" style="font-size:12.5px;margin-top:16px">
    {{ __('How these are worked out: likely range = spot ± spot × ATM implied volatility ÷ √252 (one standard deviation for one day); range till expiry = spot ± ATM straddle price; support / resistance = strikes with the most put / call open interest; stock lists use today\'s price and open-interest change from NSE.') }}
    <a href="{{ route('watch', ['view' => 'full']) }}">{{ __('Full details') }} →</a> · <a href="{{ route('results') }}">{{ __('Results') }} →</a>
</p>
@endsection
