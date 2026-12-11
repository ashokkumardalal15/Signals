<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/** Applies the language chosen with the switch (session first, then cookie). */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->session()->get('locale') ?? $request->cookie('locale');

        if (is_string($locale) && array_key_exists($locale, config('app.available_locales', []))) {
            App::setLocale($locale);
        }

        return $next($request);
    }
}
