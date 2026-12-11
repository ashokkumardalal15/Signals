<?php

namespace App\Http\Controllers;

use App\MarketData\MarketDataService;
use Illuminate\Http\Response;

class DashboardController extends Controller
{
    /** First paint from stored snapshots only - no upstream calls, so it is instant. */
    public function index(MarketDataService $market)
    {
        return view('dashboard', ['blocks' => $market->stored()]);
    }

    /** One block's card HTML, refreshed through the provider chain if older than the cache TTL. */
    public function block(MarketDataService $market, string $key): Response
    {
        abort_unless(in_array($key, $market->keys(), true), 404);

        return response()
            ->view('partials.card', ['block' => $market->block($key)])
            ->header('Cache-Control', 'no-store');
    }
}
