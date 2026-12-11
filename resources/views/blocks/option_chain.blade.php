@use('App\Support\Fmt')
@php
    $prev = $block->previous();
    $prevAt = $block->previousAt();
    $tot = max(1, ($d['total_call_oi'] ?? 0) + ($d['total_put_oi'] ?? 0));
    $callShare = ($d['total_call_oi'] ?? 0) / $tot * 100;
    $maxOi = max(1, collect($d['strikes'] ?? [])->max(fn ($r) => max($r['ce_oi'], $r['pe_oi'])));
@endphp
<div class="card-sub" style="margin-top:-4px">Expiry <strong>{{ $d['expiry'] }}</strong> · Underlying <strong>{{ Fmt::num($d['underlying']) }}</strong> · ATM {{ Fmt::num($d['atm_strike'], 0) }} · {{ $d['strike_count'] }} strikes</div>

<div class="kv">
    <div><div class="k">{{ __('Total call OI') }}</div><div class="v">{{ Fmt::lakh($d['total_call_oi']) }}</div></div>
    <div><div class="k">{{ __('Total put OI') }}</div><div class="v">{{ Fmt::lakh($d['total_put_oi']) }}</div></div>
    <div><div class="k">PCR (OI)</div><div class="v">{{ Fmt::num($d['pcr'], 3) }}</div></div>
    <div><div class="k">Max call OI</div><div class="v">{{ Fmt::num($d['max_call_oi_strike'], 0) }}</div></div>
    <div><div class="k">Max put OI</div><div class="v">{{ Fmt::num($d['max_put_oi_strike'], 0) }}</div></div>
    <div><div class="k">Max pain</div><div class="v">{{ Fmt::num($d['max_pain'], 0) }}</div></div>
</div>

<div class="split" role="img" aria-label="Call OI {{ round($callShare) }}%, put OI {{ round(100 - $callShare) }}%">
    <div class="split-bar">
        <span class="c" style="width:{{ $callShare }}%" data-tip="Call OI {{ Fmt::lakh($d['total_call_oi']) }} ({{ round($callShare, 1) }}%)"></span>
        <span class="p" style="width:{{ 100 - $callShare }}%" data-tip="Put OI {{ Fmt::lakh($d['total_put_oi']) }} ({{ round(100 - $callShare, 1) }}%)"></span>
    </div>
    <div class="legend"><span><i class="lc"></i>Calls {{ round($callShare, 1) }}%</span><span><i class="lp"></i>Puts {{ round(100 - $callShare, 1) }}%</span><span class="muted">{{ __('OI in contracts') }}</span></div>
</div>

<details class="more-in">
<summary>{{ __('OI change and open interest by strike') }}</summary>
<div class="sub-h">{{ __('OI change') }}</div>
<div class="table-wrap">
<table class="data compact">
    <thead><tr><th></th><th class="n">Call OI</th><th class="n">Put OI</th><th class="n">PCR</th></tr></thead>
    <tbody>
        <tr>
            <td>{{ __('Since previous snapshot') }} <span class="muted">{{ $prevAt ? '('.$prevAt->format('d M H:i').')' : __('(none yet)') }}</span></td>
            <td class="n">{!! Fmt::delta($d['total_call_oi'], $prev['total_call_oi'] ?? null, 0, true) !!}</td>
            <td class="n">{!! Fmt::delta($d['total_put_oi'], $prev['total_put_oi'] ?? null, 0, true) !!}</td>
            <td class="n">{!! Fmt::delta($d['pcr'], $prev['pcr'] ?? null, 3) !!}</td>
        </tr>
        <tr>
            <td>{{ __('Since previous close') }} <span class="muted">(exchange)</span></td>
            <td class="n">{!! Fmt::delta($d['total_call_oi_change_day'], 0, 0, true) !!}</td>
            <td class="n">{!! Fmt::delta($d['total_put_oi_change_day'], 0, 0, true) !!}</td>
            <td class="n muted">—</td>
        </tr>
    </tbody>
</table>
</div>
<div class="card-sub" style="margin-top:6px">{{ __('Largest OI addition today: call :call · put :put', ['call' => Fmt::num($d['max_call_oi_add_strike'], 0), 'put' => Fmt::num($d['max_put_oi_add_strike'], 0)]) }}</div>

<div class="sub-h">{{ __('Open interest by strike (around ATM)') }}</div>
<div class="table-wrap">
<table class="data oi-table">
    <thead><tr><th class="n">Call Δ OI</th><th class="n">Call OI</th><th class="bar-cell"></th><th style="text-align:center">Strike</th><th class="bar-cell"></th><th>Put OI</th><th>Put Δ OI</th></tr></thead>
    <tbody>
    @foreach ($d['strikes'] ?? [] as $r)
        @php $atm = (float) $r['strike'] === (float) $d['atm_strike']; @endphp
        <tr @class(['atm' => $atm])>
            <td class="n">{{ Fmt::signedLakh($r['ce_chg_oi']) }}</td>
            <td class="n">{{ Fmt::lakh($r['ce_oi']) }}</td>
            <td class="bar-cell"><div class="oi-bar call" data-tip="{{ Fmt::num($r['strike'], 0) }} CE · OI {{ Fmt::lakh($r['ce_oi']) }} · LTP {{ Fmt::num($r['ce_ltp']) }} · IV {{ Fmt::num($r['ce_iv']) }}"><span style="width:{{ $r['ce_oi'] / $maxOi * 100 }}%"></span></div></td>
            <td class="strike">@if ($atm)<span class="tag">ATM</span>@endif{{ Fmt::num($r['strike'], 0) }}</td>
            <td class="bar-cell"><div class="oi-bar put" data-tip="{{ Fmt::num($r['strike'], 0) }} PE · OI {{ Fmt::lakh($r['pe_oi']) }} · LTP {{ Fmt::num($r['pe_ltp']) }} · IV {{ Fmt::num($r['pe_iv']) }}"><span style="width:{{ $r['pe_oi'] / $maxOi * 100 }}%"></span></div></td>
            <td>{{ Fmt::lakh($r['pe_oi']) }}</td>
            <td>{{ Fmt::signedLakh($r['pe_chg_oi']) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
</div>
<div class="legend"><span><i class="lc"></i>Call OI</span><span><i class="lp"></i>Put OI</span><span class="muted">{{ __('Δ OI = change since previous close (exchange)') }}</span></div>
</details>
