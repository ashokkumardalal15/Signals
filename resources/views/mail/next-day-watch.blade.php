@php
    use App\Support\Fmt;
    $sm = $summary;
    $d = fn ($k) => $blocks[$k]->data() ?? [];
    $pct = function ($v) {
        if ($v === null) return '<span style="color:#8a93a0">—</span>';
        $c = $v > 0 ? '#0a7d3e' : ($v < 0 ? '#c62828' : '#555');
        return '<span style="color:'.$c.';font-weight:600">'.($v > 0 ? '▲ +' : ($v < 0 ? '▼ ' : '')).number_format($v, 2).'%</span>';
    };
    $th = 'style="text-align:left;padding:6px 8px;border-bottom:1px solid #e3e6ea;font-size:12px;color:#5b6573;font-weight:600"';
    $td = 'style="padding:6px 8px;border-bottom:1px solid #eef0f3;font-size:13px"';
    $tdn = 'style="padding:6px 8px;border-bottom:1px solid #eef0f3;font-size:13px;text-align:right;white-space:nowrap"';
    $h2 = 'style="font-size:15px;margin:24px 0 8px;color:#1c2430"';
    $movers = $d('movers'); $oi = $d('oi_buildup'); $act = $d('activity'); $ev = $d('events'); $deals = $d('deals');
@endphp
<!DOCTYPE html>
<html lang="{{ ['hinglish' => 'hi-Latn', 'hi' => 'hi'][app()->getLocale()] ?? 'en' }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>
<body style="margin:0;background:#f3f5f8;font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#1c2430">
<div style="max-width:720px;margin:0 auto;padding:20px 14px">
<div style="background:#fff;border:1px solid #e3e6ea;border-radius:12px;padding:20px">

<div style="font-size:12px;color:#5b6573;font-weight:600;letter-spacing:.04em">SIGNALS · {{ __('Next-day watch') }}</div>
<h1 style="font-size:20px;margin:4px 0 2px">{{ __('At a glance for :date', ['date' => $sm['next_day']->format('D, d M Y')]) }}</h1>
<div style="font-size:12px;color:#5b6573">{{ __('Next trading day') }}@if ($sm['holidays_between'] > 0) · {{ __(':n non-trading day(s) before it', ['n' => $sm['holidays_between']]) }}@endif · {{ now(config('market.timezone'))->format('d M Y, H:i') }} IST</div>

<div style="margin:14px 0;padding:10px 12px;background:#eef4ff;border-radius:8px;font-size:12.5px;color:#28406b">
    <strong>{{ __("Today's data, not a forecast.") }}</strong> {{ __('Nobody can know which stocks will rise or fall tomorrow. This page shows what happened today; it gives no buy/sell advice and places no orders.') }}
</div>

@if (isset($checked) && $checked->isNotEmpty())
    @php
        $grp = ['index_range' => __('Index range'), 'stock_up' => __('Strength ▲'), 'stock_down' => __('Weakness ▼')];
    @endphp
    <h2 {!! $h2 !!}>{{ __('Today at :time: how the last expectations did', ['time' => config('market.outlook.check_at')]) }}</h2>
    <div style="font-size:13px;margin-bottom:6px">
        @foreach ($grp as $k => $label)
            @php $set = $checked->where('kind', $k); @endphp
            @continue($set->isEmpty())
            <span style="display:inline-block;margin:0 14px 4px 0"><strong>{{ $label }}</strong> {{ __(':h of :t right', ['h' => $set->where('outcome', 'hit')->count(), 't' => $set->count()]) }}</span>
        @endforeach
    </div>
    <table role="presentation" style="width:100%;border-collapse:collapse">
        @foreach ($checked as $p)
            <tr>
                <td style="padding:6px 8px;border-bottom:1px solid #eef0f3;width:18px">{!! $p->outcome === 'hit' ? '<span style="color:#0a7d3e;font-weight:700">✓</span>' : '<span style="color:#c62828;font-weight:700">✗</span>' !!}</td>
                <td {!! $td !!}><strong>{{ $p->symbol }}</strong> <span style="color:#8a93a0;font-size:12px">{{ $grp[$p->kind] ?? '' }}</span></td>
                <td {!! $tdn !!}>{!! $pct($p->next_change_pct) !!}</td>
                <td {!! $td !!}><span style="color:#5b6573;font-size:12px">{{ \App\Support\Why::short($p) }}</span></td>
            </tr>
        @endforeach
    </table>
    <div style="font-size:12px;margin-top:6px"><a href="{{ url('/results') }}" style="color:#1757ac">{{ __('Reasons, charts and history on the Results page') }} →</a></div>
@endif

@isset($outlook)
    <h2 {!! $h2 !!}>{{ __('Tomorrow: what to expect') }}</h2>
    @foreach ($outlook['indices'] as $sym => $i)
        @continue(! $i || $i['day_low'] === null)
        <div style="border:1px solid #e3e6ea;border-radius:10px;padding:10px 12px;margin-bottom:10px">
            <div style="font-size:13px;color:#5b6573"><strong style="color:#1c2430">{{ $sym }}</strong> · {{ __('Spot :spot · expiry :exp', ['spot' => Fmt::num($i['spot']), 'exp' => $i['expiry']]) }} · PCR {{ Fmt::num($i['pcr'], 2) }}</div>
            <div style="font-size:12px;color:#5b6573;margin-top:6px">{{ __('Likely range tomorrow') }}</div>
            <div style="font-size:20px;font-weight:700">{{ Fmt::num($i['day_low'], 0) }} – {{ Fmt::num($i['day_high'], 0) }}</div>
            <div style="font-size:13px;margin-top:4px">
                {{ __('Support') }} <strong style="color:#0a7d3e">{{ Fmt::num($i['support'], 0) }}</strong> ·
                {{ __('Resistance') }} <strong style="color:#c62828">{{ Fmt::num($i['resistance'], 0) }}</strong> ·
                Max pain {{ Fmt::num($i['max_pain'], 0) }}
                @if ($i['straddle']) · {{ __('Range till expiry') }} {{ Fmt::num($i['expiry_low'], 0) }} – {{ Fmt::num($i['expiry_high'], 0) }}@endif
            </div>
            <div style="font-size:12.5px;color:#5b6573;margin-top:4px">
                @if ($i['tone'] === 'put_heavy'){{ __('PCR :pcr: more puts written than calls. Traders usually read this as support below / a mildly positive tone.', ['pcr' => Fmt::num($i['pcr'], 2)]) }}
                @elseif ($i['tone'] === 'call_heavy'){{ __('PCR :pcr: more calls written than puts. Traders usually read this as pressure above / a mildly negative tone.', ['pcr' => Fmt::num($i['pcr'], 2)]) }}
                @elseif ($i['tone']){{ __('PCR :pcr: puts and calls are balanced; no clear tone.', ['pcr' => Fmt::num($i['pcr'], 2)]) }}@endif
            </div>
        </div>
    @endforeach
    <table role="presentation" style="width:100%;border-collapse:collapse">
        <tr><th {!! $th !!}>{{ __('Stocks showing strength (long buildup)') }}</th><th {!! $th !!}></th><th style="width:16px"></th><th {!! $th !!}>{{ __('Stocks showing weakness (short buildup)') }}</th><th {!! $th !!}></th></tr>
        @for ($k = 0; $k < max(count($outlook['up']), count($outlook['down']), 1); $k++)
            @php $u = $outlook['up'][$k] ?? null; $w = $outlook['down'][$k] ?? null; @endphp
            <tr>
                <td {!! $td !!}>{{ $u['symbol'] ?? ($k === 0 ? __('No stock met the rule today.') : '') }}</td><td {!! $tdn !!}>{!! $u ? $pct($u['change_pct']).' <span style="color:#8a93a0">OI '.Fmt::signed($u['oi_change_pct'], 1, '%').'</span>' : '' !!}</td>
                <td></td>
                <td {!! $td !!}>{{ $w['symbol'] ?? ($k === 0 ? __('No stock met the rule today.') : '') }}</td><td {!! $tdn !!}>{!! $w ? $pct($w['change_pct']).' <span style="color:#8a93a0">OI '.Fmt::signed($w['oi_change_pct'], 1, '%').'</span>' : '' !!}</td>
            </tr>
        @endfor
    </table>
    @php $r = $outlook['record']; @endphp
    <div style="font-size:12px;color:#5b6573;margin-top:6px">
        @if (($r['stock_up']['days'] ?? 0) >= 5)
            {{ __('Track record (last :d days): :pct% :what (:h of :t), average next-day move :avg%.', ['d' => $r['stock_up']['days'], 'pct' => $r['stock_up']['pct'], 'what' => __('were higher at 3 pm next day'), 'h' => $r['stock_up']['hits'], 't' => $r['stock_up']['total'], 'avg' => Fmt::signed($r['stock_up']['avg_next'], 2)]) }}
        @else
            {{ __('Track record: building up (:n days so far). Lists are saved every trading day after the close and checked against the next day.', ['n' => $r['stock_up']['days'] ?? 0]) }}
        @endif
    </div>

    <h2 {!! $h2 !!}>{{ __('Full details') }}</h2>
@endisset

<table role="presentation" style="width:100%;border-collapse:collapse">
    @foreach (array_filter([
        'NIFTY 50' => $sm['nifty'] ? Fmt::num($sm['nifty']['last']).' &nbsp;'.$pct($sm['nifty']['change_pct']) : null,
        'Bank NIFTY' => $sm['banknifty'] ? Fmt::num($sm['banknifty']['last']).' &nbsp;'.$pct($sm['banknifty']['change_pct']) : null,
        'GIFT Nifty' => $sm['gift'] ? Fmt::num($sm['gift']['last']).($sm['gift_vs_nifty'] !== null ? ' ('.Fmt::signed($sm['gift_vs_nifty'], 1).' '.e(__('vs NIFTY')).')' : '') : null,
        'India VIX' => $sm['vix'] ? Fmt::num($sm['vix']['last']).' &nbsp;'.$pct($sm['vix']['change_pct']) : null,
        'FII / FPI net ('.e($sm['fii_date']).')' => $sm['fii'] !== null ? '₹ '.Fmt::signed($sm['fii'], 2).' Cr' : null,
        'DII net' => $sm['dii'] !== null ? '₹ '.Fmt::signed($sm['dii'], 2).' Cr' : null,
        e(__('NSE advances / declines')) => $sm['breadth'] ? $sm['breadth']['advances'].' / '.$sm['breadth']['declines'] : null,
        'S&amp;P 500' => isset($sm['sp500']['change_pct']) ? $pct($sm['sp500']['change_pct']) : null,
        'Nasdaq' => isset($sm['nasdaq']['change_pct']) ? $pct($sm['nasdaq']['change_pct']) : null,
        'Brent ($)' => isset($sm['brent']['price']) ? Fmt::num($sm['brent']['price']).' &nbsp;'.$pct($sm['brent']['change_pct'] ?? null) : null,
        'USD / INR' => isset($sm['usdinr']['price']) ? Fmt::num($sm['usdinr']['price']).' &nbsp;'.$pct($sm['usdinr']['change_pct'] ?? null) : null,
    ]) as $k => $v)
        <tr><td {!! $td !!}>{!! $k !!}</td><td {!! $tdn !!}>{!! $v !!}</td></tr>
    @endforeach
</table>

<h2 {!! $h2 !!}>{{ __('Options') }}</h2>
<table role="presentation" style="width:100%;border-collapse:collapse">
    <tr><th {!! $th !!}></th><th {!! $th !!}>{{ __('Expiry') }}</th><th {!! $th !!}>PCR</th><th {!! $th !!}>Max pain</th><th {!! $th !!}>{{ __('Max call OI') }}</th><th {!! $th !!}>{{ __('Max put OI') }}</th></tr>
    @foreach ($sm['chains'] as $sym => $c)
        <tr><td {!! $td !!}><strong>{{ $sym }}</strong></td>
        @if ($c)<td {!! $td !!}>{{ $c['expiry'] }}</td><td {!! $tdn !!}>{{ Fmt::num($c['pcr'], 3) }}</td><td {!! $tdn !!}>{{ Fmt::num($c['max_pain'], 0) }}</td><td {!! $tdn !!}>{{ Fmt::num($c['max_call'], 0) }}</td><td {!! $tdn !!}>{{ Fmt::num($c['max_put'], 0) }}</td>
        @else<td colspan="5" {!! $td !!}>{{ __('No stored data yet') }}</td>@endif</tr>
    @endforeach
</table>

@foreach (['nifty' => 'NIFTY 50', 'banknifty' => 'Bank NIFTY'] as $g => $title)
    @continue(empty($movers[$g]))
    <h2 {!! $h2 !!}>{{ $title }} · {{ __('Top gainers') }} / {{ __('Top losers') }}</h2>
    <table role="presentation" style="width:100%;border-collapse:collapse">
        @for ($i = 0; $i < max(count($movers[$g]['gainers'] ?? []), count($movers[$g]['losers'] ?? [])); $i++)
            @php $gr = $movers[$g]['gainers'][$i] ?? null; $lr = $movers[$g]['losers'][$i] ?? null; @endphp
            <tr>
                <td {!! $td !!}>{{ $gr['symbol'] ?? '' }}</td><td {!! $tdn !!}>{!! $gr ? $pct($gr['change_pct']) : '' !!}</td>
                <td style="width:16px"></td>
                <td {!! $td !!}>{{ $lr['symbol'] ?? '' }}</td><td {!! $tdn !!}>{!! $lr ? $pct($lr['change_pct']) : '' !!}</td>
            </tr>
        @endfor
    </table>
@endforeach

@if ($oi)
    <h2 {!! $h2 !!}>{{ __('Open Interest Buildup Today') }}</h2>
    <div style="font-size:13px;margin-bottom:6px">
        {{ __('Long buildup') }}: <strong>{{ $oi['counts']['long_buildup'] ?? 0 }}</strong> ·
        {{ __('Short buildup') }}: <strong>{{ $oi['counts']['short_buildup'] ?? 0 }}</strong> ·
        {{ __('Short covering') }}: <strong>{{ $oi['counts']['short_covering'] ?? 0 }}</strong> ·
        {{ __('Long unwinding') }}: <strong>{{ $oi['counts']['long_unwinding'] ?? 0 }}</strong>
    </div>
    <table role="presentation" style="width:100%;border-collapse:collapse">
        <tr><th {!! $th !!}>{{ __('Stocks: biggest OI increase') }}</th><th {!! $th !!}>{{ __('Price %') }}</th><th {!! $th !!}>{{ __('OI chg %') }}</th></tr>
        @foreach (array_slice($oi['oi_up'] ?? [], 0, 10) as $r)
            <tr><td {!! $td !!}>{{ $r['symbol'] }}</td><td {!! $tdn !!}>{!! $pct($r['change_pct']) !!}</td><td {!! $tdn !!}>{{ Fmt::signed($r['oi_change_pct'], 1, '%') }}</td></tr>
        @endforeach
    </table>
@endif

@if ($act)
    <h2 {!! $h2 !!}>{{ __('Market Activity Today') }}</h2>
    <div style="font-size:13px">
        {{ __('New 52-week highs') }}: <strong>{{ $act['high52']['count'] ?? '—' }}</strong> ·
        {{ __('New 52-week lows') }}: <strong>{{ $act['low52']['count'] ?? '—' }}</strong> ·
        {{ __('Upper / lower circuit') }}: <strong>{{ $act['bands']['upper_count'] ?? '—' }} / {{ $act['bands']['lower_count'] ?? '—' }}</strong>
    </div>
@endif

@if (! empty($ev['upcoming']))
    <h2 {!! $h2 !!}>{{ __('Upcoming board meetings & results (from today)') }}</h2>
    <table role="presentation" style="width:100%;border-collapse:collapse">
        @foreach (array_slice($ev['upcoming'], 0, 12) as $r)
            <tr><td {!! $td !!} width="90">{{ $r['date'] }}</td><td {!! $td !!}><strong>{{ $r['symbol'] }}</strong> · <span style="color:#5b6573">{{ \Illuminate\Support\Str::limit($r['purpose'], 90) }}</span></td></tr>
        @endforeach
    </table>
@endif

@if (! empty($deals['bulk']['top']) || ! empty($deals['block']['top']))
    <h2 {!! $h2 !!}>{{ __('Bulk, Block & Short Deals') }} <span style="font-size:12px;color:#5b6573;font-weight:400">({{ $deals['date'] ?? '' }})</span></h2>
    <table role="presentation" style="width:100%;border-collapse:collapse">
        @foreach (array_slice(array_merge($deals['bulk']['top'] ?? [], $deals['block']['top'] ?? []), 0, 8) as $r)
            <tr><td {!! $td !!}><strong>{{ $r['symbol'] }}</strong> · <span style="color:#5b6573">{{ \Illuminate\Support\Str::limit($r['client'] ?? '', 40) }}</span></td>
                <td {!! $td !!}>{{ $r['side'] === 'BUY' ? __('Buy') : __('Sell') }}</td><td {!! $tdn !!}>₹ {{ Fmt::num($r['value_cr']) }} Cr</td></tr>
        @endforeach
    </table>
@endif

@if ($newsStocks->isNotEmpty())
    <h2 {!! $h2 !!}>{{ __('Stocks in the news') }}</h2>
    @foreach ($newsStocks->take(8) as $s)
        <div style="font-size:13px;padding:6px 0;border-bottom:1px solid #eef0f3">
            <strong>{{ $s['symbol'] }}</strong> {!! $s['change_pct'] !== null ? $pct($s['change_pct']) : '' !!}
            @php $n = $s['items']->first(); @endphp
            <br><a href="{{ $n->link }}" style="color:#1d5fbf;text-decoration:none">{{ $n->displayTitle() }}</a> <span style="color:#8a93a0">· {{ $n->source }}</span>
        </div>
    @endforeach
@endif

<p style="margin:22px 0 0;font-size:13px"><a href="{{ $url }}" style="background:#1d5fbf;color:#fff;padding:9px 14px;border-radius:8px;text-decoration:none;display:inline-block">{{ __('Open Next-day watch') }} →</a></p>
<p style="margin:14px 0 0;font-size:11.5px;color:#8a93a0">{{ __('Sources: NSE, Yahoo Finance and public news feeds; unofficial and may be delayed. The link works on the computer running the app.') }}</p>
</div>
</div>
</body>
</html>
