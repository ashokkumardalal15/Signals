{{-- Latest saved readings followed live through their next session. Colours get stronger from 09:15 to the check time. --}}
@php
    $lv = $live;
    $state = $lv['state'];
    $mix = $state === 'upcoming' ? 0 : (int) round(14 + 71 * $lv['progress']);
    $dark = $mix >= 50;
    $tile = fn ($ok) => 'lv-tile pop'.($ok === null ? '' : ($ok ? ' ok' : ' bad')).($ok !== null && $dark ? ' dark' : '');
    $mark = fn ($ok) => $ok === null ? '' : ($ok ? '✓' : '✗');
    $spark = fn ($r, $dir) => 'tabindex="0" role="button" aria-haspopup="dialog" data-pop-title="'.e($r['symbol']).'" data-spark-date="'.e($lv['next_date']).'" data-spark-symbol="'.e($r['symbol']).'" data-spark-ref="'.e($r['ref']).'" data-spark-dir="'.$dir.'"'
        .($dir === 'range' ? ' data-spark-lo="'.e($r['low']).'" data-spark-hi="'.e($r['high']).'"' : '');
    $nextDay = \Carbon\Carbon::parse($lv['next_date'])->translatedFormat('D, d M');
    $pickDay = \Carbon\Carbon::parse($lv['pick_date'])->translatedFormat('D, d M');
    $signed = fn ($v) => $v === null ? '—' : \App\Support\Fmt::signed($v, 2, '%');
    $num = fn ($v, $d = 2) => \App\Support\Fmt::num($v, $d);
    $tally = function (array $t) use ($state) {
        if ($state === 'upcoming' || $t['total'] === 0) {
            return __(':n saved', ['n' => $t['total']]);
        }

        return __(':ok of :n as expected', ['ok' => $t['ok'], 'n' => $t['known']]);
    };
    $groups = ['up' => __('Strength: expected higher'), 'down' => __('Weakness: expected lower')];
@endphp
<section class="card live-picks" id="live-picks" data-state="{{ $state }}" data-url="{{ route('watch.live') }}" style="--mix: {{ $mix }}%">
    <div class="card-head">
        <div>
            <h2 class="card-title">{{ __('Expectations live: :date', ['date' => $nextDay]) }}</h2>
            <div class="card-sub">
                @if ($state === 'upcoming')
                    {{ __('Saved on :pick after the close. Colours start at 09:15 on :next.', ['pick' => $pickDay, 'next' => $nextDay]) }}
                @elseif ($state === 'live')
                    {{ __('NSE prices :time · checked at :check · updates every minute', ['time' => $lv['time'] ?? '—', 'check' => $lv['check_at']]) }}
                @else
                    {{ __('Final at :check (NSE prices :time). Reasons are on the Results page.', ['check' => $lv['check_at'], 'time' => $lv['time'] ?? '—']) }}
                @endif
            </div>
        </div>
        <span class="badge {{ $state === 'live' ? 'live' : '' }}">{{ $state === 'live' ? __('Live') : ($state === 'final' ? __('Final') : __('Starts 09:15')) }}</span>
    </div>
    <div class="card-body">
        <div class="lv-time" role="img" aria-label="{{ __(':p% of the session till :check', ['p' => (int) round($lv['progress'] * 100), 'check' => $lv['check_at']]) }}">
            <span class="fill" style="width:{{ round($lv['progress'] * 100, 1) }}%"></span><b>09:15</b><b>{{ $lv['check_at'] }}</b>
        </div>
        <p class="lv-legend">
            <span><i class="sw ok"></i>{{ __('Moving as expected') }}</span>
            <span><i class="sw bad"></i>{{ __('Moving against') }}</span>
            <span class="muted">{{ __('Darker as :check comes closer · hover or tap a name for its chart', ['check' => $lv['check_at']]) }}</span>
        </p>

        @if ($lv['index'])
            <div class="lv-group-h">{{ __('Index: likely range') }} <span>{{ __(':ok of :n inside', ['ok' => $lv['tally']['index']['ok'], 'n' => $lv['tally']['index']['known']]) }}</span></div>
            <div class="lv-grid idx">
                @foreach ($lv['index'] as $r)
                    <div class="{{ $tile($r['ok']) }}" {!! $spark($r, 'range') !!}>
                        <div class="s"><span>{{ $r['symbol'] }}<span class="mark">{{ $mark($r['ok']) }}</span></span> @if ($r['last'] !== null)<span class="c">{{ $signed($r['chg']) }}</span>@endif</div>
                        <div class="v">{{ $r['last'] !== null ? $num($r['last']) : __('close :p', ['p' => $num($r['ref'])]) }}</div>
                        <div class="p">
                            {{ __('Range :lo – :hi', ['lo' => $num($r['low'], 0), 'hi' => $num($r['high'], 0)]) }}
                            @if ($r['pos'] === 'inside') · {{ __('inside') }}
                            @elseif ($r['pos'] === 'above') · {{ __('above the range') }}
                            @elseif ($r['pos'] === 'below') · {{ __('below the range') }}
                            @endif
                            @if ($r['day_low'] !== null && $r['day_high'] !== null)<br>{{ __('Day :lo – :hi', ['lo' => $num($r['day_low'], 0), 'hi' => $num($r['day_high'], 0)]) }}@endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        @foreach ($groups as $k => $label)
            @if ($lv[$k])
                <div class="lv-group-h">{{ $label }} <span>{{ $tally($lv['tally'][$k]) }}</span></div>
                <div class="lv-grid">
                    @foreach ($lv[$k] as $r)
                        <div class="{{ $tile($r['ok']) }}" {!! $spark($r, $k) !!}>
                            <div class="s"><span>{{ $r['symbol'] }}<span class="mark">{{ $mark($r['ok']) }}</span></span></div>
                            <div class="c">{{ $state === 'upcoming' ? ($k === 'up' ? '▲' : '▼') : $signed($r['chg']) }}</div>
                            <div class="p">{{ $r['last'] !== null ? $num($r['last']) : __('close :p', ['p' => $num($r['ref'])]) }}</div>
                        </div>
                    @endforeach
                </div>
            @endif
        @endforeach
    </div>
</section>
