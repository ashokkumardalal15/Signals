<?php

namespace App\Http\Controllers;

use App\MarketData\Outlook;
use App\MarketData\WatchMailer;
use App\MarketData\WatchSummary;
use App\Models\MarketSnapshot;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** "Next-day watch": today's facts to review before tomorrow. No forecasts. */
class WatchController extends Controller
{
    public function __invoke(Request $request, WatchSummary $watch, Outlook $outlook)
    {
        $data = $watch->build() + ['mail' => Cache::get('watch_mail:last')];

        if ($request->query('view') === 'full') {
            return view('watch', $data);
        }

        // Session the short view's lists come from, for the hover charts.
        $dataDate = MarketSnapshot::where('key', 'oi_buildup')->latest('captured_at')->value('captured_at');

        return view('watch-short', $data + ['outlook' => $outlook->build($data['blocks']->map->data()->all()), 'live' => $outlook->live(),
            'dataDate' => $dataDate ? Carbon::parse($dataDate)->timezone(config('market.timezone'))->toDateString() : now(config('market.timezone'))->toDateString()]);
    }

    /** One symbol's prices through a session, for the hover chart. */
    public function intraday(Request $request, Outlook $outlook)
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'symbol' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9&\-]+$/']]);

        return response()->json(['symbol' => $data['symbol'], 'date' => $data['date'], 'check_at' => config('market.outlook.check_at'),
            'points' => $outlook->intraday($data['date'], $data['symbol'])])->header('Cache-Control', 'private, max-age=60');
    }

    /** The live panel alone, for the page to refresh it every minute (stored data only, no NSE call). */
    public function live(Outlook $outlook)
    {
        $live = $outlook->live();

        return $live ? response()->view('partials.live-picks', ['live' => $live])->header('Cache-Control', 'no-store') : response()->noContent();
    }

    /** Send the daily e-mail now (to MARKET_MAIL_TO). */
    public function mail(WatchMailer $mailer)
    {
        $r = $mailer->send();

        return redirect()->route('watch')->with($r['ok'] ? 'status' : 'error',
            $r['ok'] ? __('E-mail sent to :to.', ['to' => $r['to']]) : __('E-mail failed: :error', ['error' => $r['error']]));
    }
}
