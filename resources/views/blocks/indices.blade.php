@use('App\Support\Fmt')
<div class="tiles">
    @foreach ($d['key_indices'] ?? [] as $i)
        <div class="tile">
            <div class="tile-name" title="{{ $i['name'] }}">{{ $i['name'] }}</div>
            <div class="tile-value">{{ Fmt::num($i['last']) }}</div>
            {!! Fmt::chg($i['change'], $i['change_pct']) !!}
            <div class="tile-sub">O {{ Fmt::num($i['open']) }} · H {{ Fmt::num($i['high']) }} · L {{ Fmt::num($i['low']) }}</div>
        </div>
    @endforeach
</div>

<div class="grid" style="margin-top:16px;gap:24px">
    <div class="span-4">
        @php
            $b = ($d['breadth'] ?? []) + ['advances' => 0, 'declines' => 0, 'unchanged' => 0];
            $tot = max(1, $b['advances'] + $b['declines'] + $b['unchanged']);
        @endphp
        <div class="sub-h mt-0">{{ __('Market breadth · :universe constituents', ['universe' => $b['universe'] ?? 'NSE']) }}</div>
        <div class="breadth-bar" role="img" aria-label="{{ __('Advances :a, declines :d, unchanged :u', ['a' => $b['advances'], 'd' => $b['declines'], 'u' => $b['unchanged']]) }}">
            <span class="a" style="width:{{ $b['advances'] / $tot * 100 }}%" data-tip="{{ __('Advances') }} {{ $b['advances'] }}"></span>
            <span class="u" style="width:{{ $b['unchanged'] / $tot * 100 }}%" data-tip="{{ __('Unchanged') }} {{ $b['unchanged'] }}"></span>
            <span class="d" style="width:{{ $b['declines'] / $tot * 100 }}%" data-tip="{{ __('Declines') }} {{ $b['declines'] }}"></span>
        </div>
        <div class="kv">
            <div><div class="k">{{ __('Advances') }}</div><div class="v chg up">▲ {{ Fmt::num($b['advances'], 0) }}</div></div>
            <div><div class="k">{{ __('Declines') }}</div><div class="v chg down">▼ {{ Fmt::num($b['declines'], 0) }}</div></div>
            <div><div class="k">A/D ratio</div><div class="v">{{ $b['declines'] ? number_format($b['advances'] / $b['declines'], 2) : '—' }}</div></div>
        </div>
        @php $n = collect($d['key_indices'] ?? [])->firstWhere('name', 'NIFTY 50'); @endphp
        @if ($n)
            <div class="kv">
                <div><div class="k">{{ __('NIFTY prev close') }}</div><div class="v">{{ Fmt::num($n['prev_close']) }}</div></div>
                <div><div class="k">{{ __('52W high') }}</div><div class="v">{{ Fmt::num($n['year_high']) }}</div></div>
                <div><div class="k">{{ __('52W low') }}</div><div class="v">{{ Fmt::num($n['year_low']) }}</div></div>
                <div><div class="k">NIFTY P/E</div><div class="v">{{ Fmt::num($n['pe']) }}</div></div>
            </div>
        @endif
    </div>
    <div class="span-8">
        <div class="sub-h mt-0">{{ __('Sector indices · % change today') }}</div>
        @php $maxAbs = max(0.5, collect($d['sectors'] ?? [])->max(fn ($s) => abs($s['change_pct'] ?? 0))); @endphp
        <div style="columns: 2 280px; column-gap: 28px">
            @foreach ($d['sectors'] ?? [] as $s)
                @php $dir = Fmt::dir($s['change_pct']); $w = min(50, abs($s['change_pct'] ?? 0) / $maxAbs * 50); @endphp
                <div class="sector-row" style="break-inside: avoid">
                    <span class="name" title="{{ $s['name'] }}">{{ \Illuminate\Support\Str::after($s['name'], 'NIFTY ') }}</span>
                    <span class="sector-track" data-tip="{{ $s['name'] }}: {{ Fmt::num($s['last']) }} ({{ Fmt::signed($s['change_pct'], 2, '%') }})"><span class="{{ $dir }}" style="width:{{ $w }}%"></span></span>
                    <span class="val">{!! Fmt::chg(null, $s['change_pct']) !!}</span>
                </div>
            @endforeach
        </div>
    </div>
</div>
