@php
    $spans = [
        'indices' => 'span-12', 'gift_nifty' => 'span-3', 'india_vix' => 'span-3', 'futures_premium' => 'span-6',
        'option_chain_nifty' => 'span-6', 'option_chain_banknifty' => 'span-6',
        'movers' => 'span-12', 'oi_buildup' => 'span-12', 'activity' => 'span-12', 'events' => 'span-6', 'deals' => 'span-6',
        'fii_dii' => 'span-4', 'us_markets' => 'span-4', 'asia_markets' => 'span-4', 'commodities_fx' => 'span-12',
    ];
    $d = $block->data();
    $updated = $block->updatedAt();
@endphp
<section class="card {{ $spans[$block->key] ?? 'span-6' }}" data-block="{{ $block->key }}" data-needs-refresh="{{ $block->needsRefresh ? 1 : 0 }}" aria-busy="{{ $block->needsRefresh ? 'true' : 'false' }}">
    <div class="card-head">
        <div>
            <h2 class="card-title">{{ __($block->label()) }}</h2>
            @if (! empty($d['exchange_time']))
                <div class="card-sub">{{ __('Exchange time :time', ['time' => $d['exchange_time']]) }}</div>
            @endif
        </div>
        <div class="card-meta">
            @if (! $block->available())
                <span class="badge down"><span class="dot"></span>{{ __('Unavailable') }}</span>
            @elseif ($block->stale)
                <span class="badge stale" title="{{ __('Source failing - showing last stored data') }}"><span class="dot"></span>{{ __('Stale') }}</span>
            @elseif ($block->needsRefresh)
                <span class="badge" data-role="status">{{ __('Refreshing…') }}</span>
            @else
                <span class="badge live"><span class="dot"></span>Live</span>
            @endif
            @if ($block->source())
                <span class="badge">{{ $block->source() }}</span>
            @endif
            <div style="margin-top:4px">
                {{ __('Last updated') }}
                <span class="updated">{{ $updated ? $updated->format('d M, H:i:s') : __('never') }}</span>
                <button type="button" class="btn btn-sm" data-refresh="{{ $block->key }}" title="{{ __('Refresh this block') }}" aria-label="{{ __('Refresh this block') }}" style="padding:0 6px;margin-left:4px">↻</button>
            </div>
        </div>
    </div>
    <div class="card-body">
        @if ($block->error)
            <div class="block-error" role="status">⚠ {{ $block->available() ? __('Source failed, showing last stored data.') : __('Source failed and no stored data yet.') }} <span class="muted">{{ \Illuminate\Support\Str::limit($block->error, 220) }}</span></div>
        @endif
        @if ($d)
            @include('blocks.'.$block->key, ['d' => $d, 'block' => $block])
        @elseif (! $block->error)
            <div class="empty"><strong>{{ __('Loading…') }}</strong>{{ __('No stored data yet - fetching from source.') }}</div>
        @endif
    </div>
</section>
