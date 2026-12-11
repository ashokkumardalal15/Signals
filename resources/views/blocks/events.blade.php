<div class="sub-h mt-0">{{ __('Upcoming board meetings & results (from today)') }}</div>
<div class="table-wrap">
<table class="data compact">
    <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Stock') }}</th><th>{{ __('Purpose') }}</th></tr></thead>
    <tbody>
    @forelse ($d['upcoming'] ?? [] as $r)
        <tr>
            <td>{{ $r['date'] }}</td>
            <td><strong>{{ $r['symbol'] }}</strong><div class="muted" style="font-size:11.5px">{{ \Illuminate\Support\Str::limit($r['company'], 34) }}</div></td>
            <td class="wrap" title="{{ $r['purpose'] }}">{{ \Illuminate\Support\Str::limit($r['purpose'], 110) }}</td>
        </tr>
    @empty
        <tr><td colspan="3" class="muted">{{ $d['upcoming'] === null ? __('Source failed') : __('None') }}</td></tr>
    @endforelse
    </tbody>
</table>
</div>
<div class="sub-h">{{ __('Latest ex-dates (dividend, split, bonus)') }}</div>
<div class="table-wrap">
<table class="data compact">
    <thead><tr><th>{{ __('Ex-date') }}</th><th>{{ __('Stock') }}</th><th>{{ __('Action') }}</th></tr></thead>
    <tbody>
    @forelse ($d['actions'] ?? [] as $r)
        <tr><td>{{ $r['date'] }}</td><td><strong>{{ $r['symbol'] }}</strong></td><td class="wrap">{{ $r['purpose'] }}</td></tr>
    @empty
        <tr><td colspan="3" class="muted">{{ __('None') }}</td></tr>
    @endforelse
    </tbody>
</table>
</div>
