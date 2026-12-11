@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
@php
    $order = ['indices', 'gift_nifty', 'india_vix', 'futures_premium', 'option_chain_nifty', 'option_chain_banknifty', 'fii_dii', 'us_markets', 'asia_markets', 'commodities_fx'];
@endphp
<div class="page-head">
    <div>
        <h1>Pre-market dashboard</h1>
        <p>{{ __('NIFTY 50 & Bank NIFTY · raw signals with per-block timestamps (IST)') }}</p>
    </div>
    <div class="tools">
        <label class="toggle"><input type="checkbox" id="autoRefresh"> {{ __('Auto-refresh 60s') }}</label>
        <button class="btn" type="button" id="refreshAll">↻ {{ __('Refresh all') }}</button>
    </div>
</div>
<div class="notice slim" role="note"><span class="pop" tabindex="0">ⓘ <strong>{{ __('Information only.') }}</strong> <i class="pop-i">▸</i><template class="pop-body"><p>{{ __('Raw market data, no buy/sell recommendations, and this app never places orders. Public sources (NSE, Yahoo) are unofficial and may be delayed or blocked.') }}</p></template></span></div>

<div class="grid" id="blocks">
    @foreach ($order as $key)
        @isset($blocks[$key])
            @include('partials.card', ['block' => $blocks[$key]])
        @endisset
    @endforeach
</div>
@endsection

@push('scripts')
@include('partials.block-refresh')
@endpush
