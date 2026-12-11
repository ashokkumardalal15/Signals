@extends('layouts.app')
@section('title', 'Journal')
@section('content')
@use('App\Support\Fmt')
<div class="page-head">
    <div>
        <h1>{{ __('Decision journal') }}</h1>
        <p>{{ __('Personal notes only. Signals are captured automatically from the latest stored snapshots when you save.') }}</p>
    </div>
</div>

@if (session('status'))
    <div class="flash">{{ session('status') }}</div>
@endif
@if ($errors->any())
    <div class="errors">{{ $errors->first() }}</div>
@endif

<div class="grid">
    <section class="card span-4" style="align-self:start">
        <div class="card-head"><h2 class="card-title">{{ __('New entry') }}</h2></div>
        <div class="card-body">
            <form method="POST" action="{{ route('journal.store') }}" class="form-grid">
                @csrf
                <div>
                    <label class="f" for="entry_date">{{ __('Date') }}</label>
                    <input class="in" type="date" id="entry_date" name="entry_date" value="{{ old('entry_date', now(config('market.timezone'))->toDateString()) }}" required>
                </div>
                <div>
                    <label class="f" for="decision_note">Decision note</label>
                    <textarea class="in" id="decision_note" name="decision_note" required maxlength="5000" placeholder="{{ __('What did you decide and why?') }}">{{ old('decision_note') }}</textarea>
                </div>
                <div>
                    <label class="f" for="next_day_result">{{ __('Next-day result') }} <span class="muted">{{ __('(optional, can be added later)') }}</span></label>
                    <textarea class="in" id="next_day_result" name="next_day_result" maxlength="5000" style="min-height:60px">{{ old('next_day_result') }}</textarea>
                </div>
                <div>
                    <div class="f">{{ __('Signals that will be saved') }}
                        <span class="muted">· {{ $latest['as_of'] ? __('as of :time', ['time' => $latest['as_of']->timezone(config('market.timezone'))->format('d M Y, H:i')]) : __('no snapshots yet') }}</span>
                    </div>
                    <div class="chips">
                        @forelse ($latest['signals'] as $k => $v)
                            <span class="chip"><b>{{ __($labels[$k] ?? $k) }}</b>{{ Fmt::num($v, is_float($v) && abs($v) < 100 ? 2 : 0) }}</span>
                        @empty
                            <span class="muted">{{ __('No snapshots stored yet - open the dashboard first.') }}</span>
                        @endforelse
                    </div>
                </div>
                <button class="btn btn-primary" type="submit" style="justify-content:center">{{ __('Save entry') }}</button>
            </form>
        </div>
    </section>

    <section class="card span-8">
        <div class="card-head">
            <h2 class="card-title">{{ __('Entries') }}</h2>
            <div class="card-meta">{{ __(':count total', ['count' => $entries->total()]) }}</div>
        </div>
        <div class="table-wrap">
            <table class="data">
                <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Decision note') }}</th><th>{{ __('Signals at the time') }}</th><th>{{ __('Next-day result') }}</th></tr></thead>
                <tbody>
                @forelse ($entries as $e)
                    <tr>
                        <td><strong>{{ $e->entry_date->format('d M Y') }}</strong><div class="card-sub">{{ __('saved :time', ['time' => $e->created_at->timezone(config('market.timezone'))->format('H:i')]) }}</div></td>
                        <td class="wrap">{!! nl2br(e($e->decision_note)) !!}</td>
                        <td class="wrap" style="min-width:260px">
                            <div class="chips">
                                @foreach ((array) $e->signals as $k => $v)
                                    <span class="chip"><b>{{ __($labels[$k] ?? $k) }}</b>{{ Fmt::num($v, is_float($v) && abs($v) < 100 ? 2 : 0) }}</span>
                                @endforeach
                            </div>
                            @if ($e->signals_as_of)
                                <div class="card-sub">{{ __('as of :time', ['time' => $e->signals_as_of->timezone(config('market.timezone'))->format('d M H:i')]) }}</div>
                            @endif
                        </td>
                        <td style="min-width:240px">
                            <form method="POST" action="{{ route('journal.result', $e) }}" class="inline-form">
                                @csrf @method('PATCH')
                                <textarea class="in" name="next_day_result" maxlength="5000" placeholder="{{ __('Enter manually') }}">{{ $e->next_day_result }}</textarea>
                                <button class="btn btn-sm" type="submit">{{ __('Save') }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4"><div class="empty"><strong>{{ __('No entries yet') }}</strong>{{ __('Use the form to record your first note.') }}</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($entries->hasPages())
            <div class="pagination">
                @if ($entries->previousPageUrl())<a class="btn btn-sm" href="{{ $entries->previousPageUrl() }}">← {{ __('Newer') }}</a>@endif
                <span class="muted" style="align-self:center">Page {{ $entries->currentPage() }} / {{ $entries->lastPage() }}</span>
                @if ($entries->nextPageUrl())<a class="btn btn-sm" href="{{ $entries->nextPageUrl() }}">{{ __('Older') }} →</a>@endif
            </div>
        @endif
    </section>
</div>
@endsection
