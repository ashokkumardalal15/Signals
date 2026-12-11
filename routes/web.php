<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BacktestController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\JournalController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\ResultsController;
use App\Http\Controllers\WatchController;
use Illuminate\Support\Facades\Route;

// Language switch (English / Hinglish), available before login too.
Route::get('/locale/{locale}', LocaleController::class)->name('locale.switch');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1')->name('login.attempt');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/blocks/{key}', [DashboardController::class, 'block'])->name('blocks.show');

    Route::get('/journal', [JournalController::class, 'index'])->name('journal.index');
    Route::post('/journal', [JournalController::class, 'store'])->name('journal.store');
    Route::patch('/journal/{entry}/result', [JournalController::class, 'updateResult'])->name('journal.result');

    Route::get('/watch', WatchController::class)->name('watch');
    Route::get('/results', ResultsController::class)->name('results');
    Route::get('/watch/live', [WatchController::class, 'live'])->name('watch.live');
    Route::get('/intraday', [WatchController::class, 'intraday'])->name('intraday');
    Route::post('/watch/mail', [WatchController::class, 'mail'])->middleware('throttle:3,1')->name('watch.mail');
    Route::get('/backtest', BacktestController::class)->name('backtest');

    Route::get('/news', [NewsController::class, 'index'])->name('news.index');
    Route::post('/news/refresh', [NewsController::class, 'refresh'])->middleware('throttle:6,1')->name('news.refresh');
});
