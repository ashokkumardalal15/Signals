@use('App\Support\Fmt')
@php
    $groups = ['nifty' => 'NIFTY 50', 'banknifty' => 'Bank NIFTY', 'fno' => __('F&O stocks')];
    $soon = function ($date) {
        try { $d = \Carbon\Carbon::createFromFormat('d-M-Y', $date)->startOfDay(); } catch (\Throwable) { return false; }
        return $d->gte(today()) && $d->lte(today()->addDays(7));
    };
@endphp
@foreach ($groups as $g => $title)
    @continue(empty($d[$g]['gainers']) && empty($d[$g]['losers']))
    <div class="sub-h {{ $loop->first ? 'mt-0' : '' }}">{{ $title }}</div>
    <div class="grid" style="gap:16px">
        @foreach (['gainers' => __('Top gainers'), 'losers' => __('Top losers')] as $side => $label)
            <div class="span-6">
                <div class="table-wrap">
                <table class="data compact">
                    <thead><tr><th>{{ $label }}</th><th class="n">LTP</th><th class="n">%</th><th class="n">{{ __('Day range') }}</th><th>{{ __('Turnover') }}</th></tr></thead>
                    <tbody>
                    @forelse ($d[$g][$side] ?? [] as $r)
                        <tr>
                            <td><strong>{{ $r['symbol'] }}</strong>
                                @if ($r['ca_ex_date'] && $soon($r['ca_ex_date']))
                                    <span class="chip" title="{{ $r['ca_purpose'] }}"><b>{{ __('Ex-date') }}</b>{{ $r['ca_ex_date'] }}</span>
                                @endif
                            </td>
                            <td class="n">{{ Fmt::num($r['ltp']) }}</td>
                            <td class="n">{!! Fmt::chg(null, $r['change_pct']) !!}</td>
                            <td class="n muted">{{ Fmt::num($r['low']) }} – {{ Fmt::num($r['high']) }}</td>
                            <td class="muted">{{ $r['turnover'] }}</td>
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
@endforeach
<p class="muted" style="margin:10px 0 0;font-size:12px">{{ __('Ex-date chip: a corporate action (dividend, split, bonus) in the next 7 days, from NSE.') }}</p>
