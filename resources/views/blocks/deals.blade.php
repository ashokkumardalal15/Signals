@use('App\Support\Fmt')
<div class="card-sub" style="margin-top:-4px">{{ __('Reported by NSE for the session of :date', ['date' => $d['date'] ?? '—']) }}</div>
@foreach (['bulk' => __('Bulk deals'), 'block' => __('Block deals'), 'short' => __('Short selling')] as $k => $label)
    <div class="sub-h">{{ $label }} <span class="muted">({{ $d[$k]['count'] ?? 0 }})</span></div>
    <div class="table-wrap">
    <table class="data compact">
        <thead><tr><th>{{ __('Stock') }}</th>@if ($k !== 'short')<th>{{ __('Buyer / seller') }}</th><th>{{ __('Side') }}</th>@endif<th class="n">{{ __('Qty') }}</th>@if ($k !== 'short')<th class="n">{{ __('Price') }}</th><th class="n">₹ Cr</th>@endif</tr></thead>
        <tbody>
        @forelse (array_slice($d[$k]['top'] ?? [], 0, $k === 'short' ? 5 : 10) as $r)
            <tr>
                <td><strong>{{ $r['symbol'] }}</strong></td>
                @if ($k !== 'short')
                    <td class="wrap" style="min-width:160px">{{ $r['client'] ?? '—' }}</td>
                    <td><span class="chg {{ $r['side'] === 'BUY' ? 'up' : 'down' }}">{{ $r['side'] === 'BUY' ? __('Buy') : __('Sell') }}</span></td>
                @endif
                <td class="n">{{ Fmt::num($r['qty'], 0) }}</td>
                @if ($k !== 'short')
                    <td class="n">{{ Fmt::num($r['price']) }}</td>
                    <td class="n">{{ Fmt::num($r['value_cr']) }}</td>
                @endif
            </tr>
        @empty
            <tr><td colspan="6" class="muted">{{ __('None') }}</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
@endforeach
