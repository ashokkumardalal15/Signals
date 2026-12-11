<?php

namespace App\Http\Controllers;

use App\MarketData\Outlook;
use App\MarketData\Results;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/** How the short view's readings turned out, by period, with reasons. */
class ResultsController extends Controller
{
    public function __invoke(Request $request, Results $results, Outlook $outlook)
    {
        $period = array_key_exists($request->query('period'), Results::PERIODS) ? $request->query('period') : '4w';
        $picks = $results->picks($period);

        // Day-by-day list, 10 pick dates per page.
        $dates = $picks->pluck('pick_date')->map->toDateString()->unique()->values();
        $page = max(1, (int) $request->query('page', 1));
        $pageDates = $dates->slice(($page - 1) * 10, 10)->values();
        $byDate = new LengthAwarePaginator(
            $pageDates->mapWithKeys(fn ($d) => [$d => $picks->filter(fn ($p) => $p->pick_date->toDateString() === $d)->values()]),
            $dates->count(), 10, $page, ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('results', [
            'period' => $period,
            'summary' => $results->summary($picks),
            'byDate' => $byDate,
            'live' => $outlook->live(),
            'charts' => $results->charts($picks),
        ]);
    }
}
