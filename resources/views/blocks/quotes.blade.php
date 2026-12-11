@use('App\Support\Fmt')
@if (! empty($asTiles))
    <div class="tiles">
        @foreach ($d['items'] ?? [] as $q)
            <div class="tile">
                <div class="tile-name" title="{{ $q['symbol'] }}">{{ $q['name'] }}</div>
                @if (isset($q['error']))
                    <div class="tile-value muted">—</div><div class="tile-sub">{{ $q['error'] }}</div>
                @else
                    <div class="tile-value">{{ Fmt::num($q['price'], $q['price'] < 10 ? 3 : 2) }}</div>
                    {!! Fmt::chg($q['change'], $q['change_pct'], $q['price'] < 10 ? 3 : 2) !!}
                    <div class="tile-sub">{{ isset($q['market_time']) ? \Carbon\Carbon::parse($q['market_time'])->timezone(config('market.timezone'))->format('d M H:i') . ' IST' : '' }}</div>
                @endif
            </div>
        @endforeach
    </div>
@else
    <table class="data compact">
        <thead><tr><th>Index</th><th class="n">Last</th><th class="n">{{ __('Change') }}</th></tr></thead>
        <tbody>
        @foreach ($d['items'] ?? [] as $q)
            <tr>
                <td>{{ $q['name'] }}<div class="card-sub">{{ isset($q['market_time']) ? \Carbon\Carbon::parse($q['market_time'])->timezone(config('market.timezone'))->format('d M H:i').' IST' : ($q['error'] ?? '') }}</div></td>
                <td class="n">{{ isset($q['price']) ? Fmt::num($q['price']) : '—' }}</td>
                <td class="n">{!! isset($q['error']) ? '<span class="muted">'.e($q['error']).'</span>' : Fmt::chg($q['change'], $q['change_pct']) !!}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif
