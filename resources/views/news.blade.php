@extends('layouts.app')
@section('title', __('News'))
@section('content')
<div class="page-head">
    <div>
        <h1>{{ __('Market news') }}</h1>
        <p>{{ __('Share-market headlines from around the world, fetched automatically every :min minutes.', ['min' => config('market.news.refresh_minutes')]) }}</p>
    </div>
    <div class="tools">
        @if ($last)
            <span class="muted">{{ __('Last fetched :time', ['time' => \Carbon\Carbon::parse($last['at'])->timezone(config('market.timezone'))->format('d M, H:i')]) }}</span>
        @endif
        <form method="POST" action="{{ route('news.refresh') }}">@csrf<button class="btn" type="submit">↻ {{ __('Fetch now') }}</button></form>
    </div>
</div>

<div class="notice slim" role="note"><span class="pop" tabindex="0">ⓘ <strong>{{ __('Information only.') }}</strong> <i class="pop-i">▸</i><template class="pop-body"><p>{{ __('Headlines link to the original publisher. Nothing here is investment advice.') }}</p></template></span></div>

@if (session('status'))
    <div class="flash">{{ session('status') }}</div>
@endif
@if ($last && ! empty($last['failed']))
    <div class="block-error">⚠ {{ __('Some feeds failed last time:') }} {{ collect($last['failed'])->map(fn ($w, $f) => "$f ($w)")->implode(', ') }}</div>
@endif

<section class="card">
    <div class="card-head">
        <form method="GET" action="{{ route('news.index') }}" class="news-filters">
            <div class="lang-switch" role="group" aria-label="{{ __('Region') }}">
                @foreach (['all' => __('All'), 'india' => __('India'), 'global' => __('Global')] as $key => $label)
                    <a href="{{ route('news.index', array_filter(['region' => $key === 'all' ? null : $key, 'q' => $q ?: null])) }}" @class(['active' => $region === $key])>{{ $label }}</a>
                @endforeach
            </div>
            @if ($region !== 'all')<input type="hidden" name="region" value="{{ $region }}">@endif
            <input class="in" type="search" name="q" value="{{ $q }}" placeholder="{{ __('Search headlines…') }}" style="max-width:280px">
        </form>
        <div class="card-meta">{{ __(':count headlines', ['count' => $items->total()]) }}</div>
    </div>
    <div class="news-list">
        @forelse ($items as $n)
            <article class="news-row">
                <span class="rg {{ $n->region === 'india' ? 'in' : '' }}" title="{{ $n->region === 'india' ? __('India') : __('Global') }}">{{ $n->region === 'india' ? 'IN' : 'GL' }}</span>
                <a class="nt" href="{{ $n->link }}" target="_blank" rel="noopener noreferrer">{{ $n->displayTitle() }}</a>
                @if ($n->displaySummary() || $n->isTranslated() || $n->keywords)
                    <span class="pop" tabindex="0" role="button" aria-label="{{ __('Details') }}" data-pop-title="{{ $n->source }}"><i class="pop-i">▸</i><template class="pop-body">
                        @if ($n->displaySummary())<p class="news-summary">{{ $n->displaySummary() }}</p>@endif
                        @if ($n->isTranslated())<p class="news-original"><span>{{ __('Original') }}:</span> {{ $n->title }}</p>@endif
                        @if ($n->keywords)<div class="chips">@foreach (array_slice($n->keywords, 0, 6) as $k)<span class="chip">{{ $k }}</span>@endforeach</div>@endif
                    </template></span>
                @endif
                <span class="nm" title="{{ $n->published_at->timezone(config('market.timezone'))->format('d M Y, H:i') }} IST">{{ $n->source }} · {{ $n->published_at->diffForHumans(short: true) }}</span>
            </article>
        @empty
            <div class="empty"><strong>{{ __('No news yet') }}</strong>{{ __('Press "Fetch now" or wait for the next automatic fetch.') }}</div>
        @endforelse
    </div>
    @if ($items->hasPages())
        <div class="pagination">
            @if ($items->previousPageUrl())<a class="btn btn-sm" href="{{ $items->previousPageUrl() }}">← {{ __('Newer') }}</a>@endif
            <span class="muted" style="align-self:center">{{ $items->currentPage() }} / {{ $items->lastPage() }}</span>
            @if ($items->nextPageUrl())<a class="btn btn-sm" href="{{ $items->nextPageUrl() }}">{{ __('Older') }} →</a>@endif
        </div>
    @endif
</section>
@endsection
