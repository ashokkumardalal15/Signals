<?php

namespace App\Http\Controllers;

use App\MarketData\BacktestService;
use App\MarketData\SignalExtractor;

class BacktestController extends Controller
{
    public function __invoke(BacktestService $backtest)
    {
        return view('backtest', [
            'rows' => $backtest->rows(),
            'times' => config('market.backtest.times'),
            'columns' => BacktestService::COLUMNS,
            'labels' => SignalExtractor::LABELS,
        ]);
    }
}
