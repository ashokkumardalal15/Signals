<?php

/*
|--------------------------------------------------------------------------
| Market Signals Dashboard configuration
|--------------------------------------------------------------------------
| Read-only, information-only. Nothing here places or modifies orders.
| Secrets (Kite keys) live in .env only.
*/

return [

    'timezone' => 'Asia/Kolkata',

    /*
     | Force every data block to come from one provider (e.g. "fake" for a
     | fully mocked dashboard). Leave empty to use the per-block chains below.
     */
    'force_provider' => env('MARKET_FORCE_PROVIDER'),

    /*
     | Provider name => class. Swap or add sources here.
     */
    'providers' => [
        'nse' => App\MarketData\Providers\NseProvider::class,
        'kite' => App\MarketData\Providers\KiteProvider::class,
        'yahoo' => App\MarketData\Providers\YahooFinanceProvider::class,
        'fake' => App\MarketData\Providers\FakeProvider::class,
    ],

    /*
     | Data block => ordered provider chain. The first provider that
     | supports the block and answers successfully wins.
     */
    'sources' => [
        'indices' => ['nse'],
        'futures_premium' => ['kite', 'nse'],
        'option_chain_nifty' => ['nse'],
        'option_chain_banknifty' => ['nse'],
        'india_vix' => ['kite', 'nse'],
        'fii_dii' => ['nse'],
        'gift_nifty' => ['nse'],
        'us_markets' => ['yahoo'],
        'asia_markets' => ['yahoo'],
        'commodities_fx' => ['yahoo'],
    ],

    'labels' => [
        'indices' => 'Indian Indices & Breadth',
        'futures_premium' => 'Futures Premium / Discount',
        'option_chain_nifty' => 'NIFTY Option Chain',
        'option_chain_banknifty' => 'BANKNIFTY Option Chain',
        'india_vix' => 'India VIX',
        'fii_dii' => 'FII / DII Provisional (₹ Cr)',
        'gift_nifty' => 'GIFT Nifty & Market Status',
        'us_markets' => 'US Markets (last close)',
        'asia_markets' => 'Asian Markets',
        'commodities_fx' => 'Commodities & Currency',
    ],

    /*
     | Caching: successful fetches are reused for cache_ttl seconds; a failed
     | source is not retried for failure_ttl seconds (the last stored snapshot
     | is shown instead, marked stale).
     */
    'cache_ttl' => (int) env('MARKET_CACHE_TTL', 60),
    'failure_ttl' => (int) env('MARKET_FAILURE_TTL', 120),

    'http' => [
        'connect_timeout' => (float) env('MARKET_HTTP_CONNECT_TIMEOUT', 4),
        'timeout' => (float) env('MARKET_HTTP_TIMEOUT', 10),
        'retries' => (int) env('MARKET_HTTP_RETRIES', 2),
        'retry_sleep_ms' => (int) env('MARKET_HTTP_RETRY_SLEEP_MS', 400),
        'user_agent' => env('MARKET_HTTP_USER_AGENT', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36'),
    ],

    'nse' => [
        // www.nseindia.com currently 301-redirects its API to www.nseindia.in.
        'base_url' => rtrim(env('NSE_BASE_URL', 'https://www.nseindia.in'), '/'),
        // After a 401/403 the NSE provider stays "blocked" for this many seconds.
        'blocked_ttl' => (int) env('NSE_BLOCKED_TTL', 300),
        'cookie_ttl' => (int) env('NSE_COOKIE_TTL', 240),
        'raw_ttl' => (int) env('NSE_RAW_TTL', 20),
        // Strikes shown each side of ATM in the option-chain table.
        'strikes_around_atm' => 8,
        'key_indices' => ['NIFTY 50', 'NIFTY BANK', 'NIFTY FINANCIAL SERVICES', 'NIFTY NEXT 50', 'NIFTY MIDCAP 100', 'NIFTY SMALLCAP 100'],
        'sector_indices' => ['NIFTY IT', 'NIFTY AUTO', 'NIFTY FMCG', 'NIFTY PHARMA', 'NIFTY METAL', 'NIFTY REALTY', 'NIFTY PSU BANK', 'NIFTY PRIVATE BANK', 'NIFTY ENERGY', 'NIFTY OIL & GAS', 'NIFTY MEDIA', 'NIFTY HEALTHCARE INDEX'],
    ],

    'kite' => [
        'base_url' => rtrim(env('KITE_BASE_URL', 'https://api.kite.trade'), '/'),
        'api_key' => env('KITE_API_KEY'),
        'api_secret' => env('KITE_API_SECRET'),
        'access_token' => env('KITE_ACCESS_TOKEN'),
        // Near-month futures change every month, so they are set in .env.
        'nifty_future' => env('KITE_NIFTY_FUTURE'),         // e.g. NFO:NIFTY26DECFUT
        'banknifty_future' => env('KITE_BANKNIFTY_FUTURE'), // e.g. NFO:BANKNIFTY26DECFUT
    ],

    'yahoo' => [
        'base_url' => rtrim(env('YAHOO_BASE_URL', 'https://query1.finance.yahoo.com'), '/'),
        'us_markets' => ['^GSPC' => 'S&P 500', '^IXIC' => 'Nasdaq Composite', '^DJI' => 'Dow Jones'],
        'asia_markets' => ['^N225' => 'Nikkei 225', '^HSI' => 'Hang Seng', '000001.SS' => 'Shanghai Composite', '^KS11' => 'KOSPI'],
        'commodities_fx' => ['BZ=F' => 'Brent Crude ($)', 'CL=F' => 'WTI Crude ($)', 'INR=X' => 'USD / INR', 'DX-Y.NYB' => 'Dollar Index', 'GC=F' => 'Gold ($/oz)', '^TNX' => 'US 10Y Yield (%)'],
    ],

    /*
     | Scheduler. Intraday blocks are fetched every minute between these
     | times on trading days; FII/DII once after the close.
     */
    'schedule' => [
        'intraday_start' => '09:15',
        'intraday_end' => '15:30',
        'intraday_keys' => ['indices', 'futures_premium', 'option_chain_nifty', 'option_chain_banknifty', 'india_vix', 'gift_nifty', 'commodities_fx'],
        'post_close_at' => env('MARKET_FII_DII_AT', '18:30'),
        'post_close_keys' => ['fii_dii', 'us_markets', 'asia_markets'],
    ],

    /*
     | NSE trading holidays. `php artisan market:holidays` syncs the official
     | list from NSE into holidays_file (also scheduled weekly). MARKET_HOLIDAYS
     | (comma-separated Y-m-d) adds manual extras. Weekends are always skipped.
     */
    'holidays_file' => env('MARKET_HOLIDAYS_FILE', storage_path('app/nse-holidays.json')),
    'holidays' => array_filter(array_map('trim', explode(',', (string) env('MARKET_HOLIDAYS', '')))),

    'backtest' => [
        'days' => 60,
        'times' => ['15:00', '15:20'],
        // Use the latest snapshot at or before the time, within this window.
        'window_minutes' => 10,
    ],
];
