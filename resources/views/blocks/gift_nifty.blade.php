@use('App\Support\Fmt')
<div class="hero">
    <span class="hero-value">{{ Fmt::num($d['last'] ?? null) }}</span>
    {!! Fmt::chg($d['change'] ?? null, $d['change_pct'] ?? null) !!}
</div>
<div class="card-sub">{{ __('GIFT Nifty near-month · expiry :expiry · :count contracts', ['expiry' => $d['expiry'] ?? '—', 'count' => Fmt::num($d['contracts_traded'] ?? null, 0)]) }}</div>
<table class="data compact" style="margin-top:12px">
    <tbody>
    @foreach ($d['markets'] ?? [] as $m)
        <tr>
            <td>{{ ucfirst($m['market']) }}</td>
            <td class="n"><span class="pill {{ strcasecmp($m['status'], 'Open') === 0 ? 'up' : 'down' }}">{{ $m['status'] }}</span></td>
        </tr>
    @endforeach
    </tbody>
</table>
