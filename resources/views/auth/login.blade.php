@extends('layouts.app')
@section('title', __('Sign in'))
@section('main-class', 'auth-wrap')
@section('content')
<div class="card auth-card">
    <div class="card-body">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px"><span class="brand"><span class="brand-mark">◆</span><span>Market Signals<small>{{ __('NIFTY · BANKNIFTY · read-only') }}</small></span></span>@include('partials.lang-switch')</div>
        <h1>{{ __('Sign in') }}</h1>
        <p>{{ __('Private dashboard. Information only.') }}</p>
        @if ($errors->any())
            <div class="errors">{{ $errors->first() }}</div>
        @endif
        <form method="POST" action="{{ route('login.attempt') }}" class="form-grid">
            @csrf
            <div>
                <label class="f" for="email">{{ __('Email') }}</label>
                <input class="in" id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username">
            </div>
            <div>
                <label class="f" for="password">{{ __('Password') }}</label>
                <input class="in" id="password" name="password" type="password" required autocomplete="current-password">
            </div>
            <label class="toggle"><input type="checkbox" name="remember" value="1"> {{ __('Keep me signed in') }}</label>
            <button class="btn btn-primary" type="submit" style="justify-content:center;padding:10px">{{ __('Sign in') }}</button>
        </form>
    </div>
</div>
@endsection
