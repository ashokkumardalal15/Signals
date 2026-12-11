<?php

/*
|--------------------------------------------------------------------------
| Signals configuration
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
        'movers' => ['nse'],
        'oi_buildup' => ['nse'],
        'events' => ['nse'],
        'deals' => ['nse'],
        'activity' => ['nse'],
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
        'movers' => 'Top Gainers & Losers Today',
        'oi_buildup' => 'Open Interest Buildup Today',
        'events' => 'Upcoming Results, Meetings & Ex-dates',
        'deals' => 'Bulk, Block & Short Deals',
        'activity' => 'Market Activity Today',
    ],

    /*
     | Caching: successful fetches are reused for cache_ttl seconds; a failed
     | source is not retried for failure_ttl seconds (the last stored snapshot
     | is shown instead, marked stale).
     */
    'cache_ttl' => (int) env('MARKET_CACHE_TTL', 60),
    // Blocks that change once or twice a day are reused for longer.
    'cache_ttl_overrides' => ['events' => 1800, 'deals' => 1800, 'fii_dii' => 900],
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
        'intraday_keys' => ['indices', 'futures_premium', 'option_chain_nifty', 'option_chain_banknifty', 'india_vix', 'gift_nifty', 'commodities_fx', 'movers', 'oi_buildup', 'activity'],
        'post_close_at' => env('MARKET_FII_DII_AT', '18:30'),
        'post_close_keys' => ['fii_dii', 'us_markets', 'asia_markets', 'events', 'deals'],
        // Before the open: overnight cues and the day's events / last session's deals.
        'pre_open_at' => env('MARKET_PRE_OPEN_AT', '08:45'),
        'pre_open_keys' => ['us_markets', 'asia_markets', 'gift_nifty', 'commodities_fx', 'events', 'deals'],
    ],

    /*
     | NSE trading holidays. `php artisan market:holidays` syncs the official
     | list from NSE into holidays_file (also scheduled weekly). MARKET_HOLIDAYS
     | (comma-separated Y-m-d) adds manual extras. Weekends are always skipped.
     */
    'holidays_file' => env('MARKET_HOLIDAYS_FILE', storage_path('app/nse-holidays.json')),
    'holidays' => array_filter(array_map('trim', explode(',', (string) env('MARKET_HOLIDAYS', '')))),

    /*
     | News: public RSS feeds. "market" feeds are kept whole; "general" feeds
     | (world/business news) are kept only when an item mentions a market
     | keyword below. Only headline, short summary and link are stored.
     */
    'news' => [
        'refresh_minutes' => (int) env('NEWS_REFRESH_MINUTES', 10),
        'keep_days' => (int) env('NEWS_KEEP_DAYS', 30),
        // Hinglish (Roman-script Hindi) headlines via Google Translate's public
        // endpoint. Only public headline/summary text is sent. If it fails or
        // is rate-limited, the English headline is shown and it retries later.
        'translate' => [
            'enabled' => (bool) env('NEWS_TRANSLATE', true),
            'url' => env('NEWS_TRANSLATE_URL', 'https://translate.googleapis.com/translate_a/single'),
            'per_run' => (int) env('NEWS_TRANSLATE_PER_RUN', 60),
            'concurrency' => 6,
            'max_tries' => 3,
            'cooldown_minutes' => 30,
        ],
        'feeds' => [
            ['name' => 'Google News · Markets', 'region' => 'india', 'kind' => 'market', 'url' => 'https://news.google.com/rss/search?q=stock+market+OR+share+market+OR+sensex+OR+nifty&hl=en-IN&gl=IN&ceid=IN:en'],
            ['name' => 'Economic Times Markets', 'region' => 'india', 'kind' => 'market', 'url' => 'https://economictimes.indiatimes.com/markets/rssfeeds/1977021501.cms'],
            ['name' => 'Mint Markets', 'region' => 'india', 'kind' => 'market', 'url' => 'https://www.livemint.com/rss/markets'],
            ['name' => 'Moneycontrol', 'region' => 'india', 'kind' => 'market', 'url' => 'https://www.moneycontrol.com/rss/marketreports.xml'],
            ['name' => 'Google News · Business', 'region' => 'global', 'kind' => 'general', 'url' => 'https://news.google.com/rss/headlines/section/topic/BUSINESS?hl=en-IN&gl=IN&ceid=IN:en'],
            ['name' => 'Google News · World', 'region' => 'global', 'kind' => 'general', 'url' => 'https://news.google.com/rss/headlines/section/topic/WORLD?hl=en-IN&gl=IN&ceid=IN:en'],
            ['name' => 'CNBC', 'region' => 'global', 'kind' => 'general', 'url' => 'https://www.cnbc.com/id/100003114/device/rss/rss.html'],
            ['name' => 'BBC Business', 'region' => 'global', 'kind' => 'general', 'url' => 'https://feeds.bbci.co.uk/news/business/rss.xml'],
            ['name' => 'BBC World', 'region' => 'global', 'kind' => 'general', 'url' => 'https://feeds.bbci.co.uk/news/world/rss.xml'],
        ],
        'keywords' => [
            'sensex', 'nifty', 'bank nifty', 'stock market', 'share market', 'stock markets', 'stocks', 'shares', 'equities', 'equity market',
            'nse', 'bse', 'sebi', 'rbi', 'repo rate', 'fed', 'federal reserve', 'interest rate', 'interest rates', 'inflation',
            'wall street', 'dow jones', 'nasdaq', 's&p 500', 'crude', 'oil price', 'oil prices', 'brent', 'gold price', 'rupee',
            'dollar index', 'bond yield', 'bond yields', 'ipo', 'earnings', 'quarterly results', 'fii', 'dii', 'fpi', 'market cap',
            'sell-off', 'selloff', 'recession', 'gdp', 'tariff', 'tariffs', 'investors', 'trading',
        ],
    ],

    /*
     | "Next-day watch" page: today's facts worth a look before tomorrow
     | (movers, OI buildup, option chains, stocks in the news). No forecasts.
     | aliases: company names searched (case-sensitive, whole words) in news
     | headlines; a symbol without aliases is searched as-is.
     */
    'watch' => [
        'top' => 10,
        'options_per_group' => 5,
        'news_hours' => 24,
        'news_stocks' => 15,
        'min_turnover_cr' => 5, // volume spurts below this turnover (₹ Cr) are hidden
        'aliases' => [
            'RELIANCE' => ['Reliance', 'RIL'], 'HDFCBANK' => ['HDFC Bank'], 'ICICIBANK' => ['ICICI Bank'], 'SBIN' => ['SBI', 'State Bank of India'],
            'AXISBANK' => ['Axis Bank'], 'KOTAKBANK' => ['Kotak Mahindra Bank', 'Kotak Bank', 'Kotak'], 'INDUSINDBK' => ['IndusInd'],
            'BANKBARODA' => ['Bank of Baroda'], 'PNB' => ['Punjab National Bank', 'PNB'], 'CANBK' => ['Canara Bank'], 'FEDERALBNK' => ['Federal Bank'],
            'IDFCFIRSTB' => ['IDFC First'], 'AUBANK' => ['AU Small Finance', 'AU Bank'], 'YESBANK' => ['Yes Bank'],
            'INFY' => ['Infosys'], 'TCS' => ['TCS', 'Tata Consultancy'], 'HCLTECH' => ['HCLTech', 'HCL Tech', 'HCL Technologies'], 'WIPRO' => ['Wipro'],
            'TECHM' => ['Tech Mahindra'], 'LTIM' => ['LTIMindtree'], 'COFORGE' => ['Coforge'], 'PERSISTENT' => ['Persistent Systems'],
            'LT' => ['Larsen', 'L&T'], 'ITC' => ['ITC'], 'HINDUNILVR' => ['Hindustan Unilever', 'HUL'], 'NESTLEIND' => ['Nestle India'],
            'TATACONSUM' => ['Tata Consumer'], 'ASIANPAINT' => ['Asian Paints'], 'TITAN' => ['Titan'], 'TRENT' => ['Trent'],
            'MARUTI' => ['Maruti'], 'M&M' => ['Mahindra & Mahindra', 'M&M'], 'TMPV' => ['Tata Motors'], 'BAJAJ-AUTO' => ['Bajaj Auto'],
            'EICHERMOT' => ['Eicher', 'Royal Enfield'], 'HEROMOTOCO' => ['Hero MotoCorp'], 'TVSMOTOR' => ['TVS Motor'],
            'BAJFINANCE' => ['Bajaj Finance'], 'BAJAJFINSV' => ['Bajaj Finserv'], 'SHRIRAMFIN' => ['Shriram Finance'], 'JIOFIN' => ['Jio Financial'],
            'HDFCLIFE' => ['HDFC Life'], 'SBILIFE' => ['SBI Life'], 'LICI' => ['LIC'],
            'SUNPHARMA' => ['Sun Pharma'], 'DRREDDY' => ["Dr Reddy's", 'Dr Reddy', "Dr. Reddy's"], 'CIPLA' => ['Cipla'],
            'APOLLOHOSP' => ['Apollo Hospitals'], 'MAXHEALTH' => ['Max Healthcare'],
            'NTPC' => ['NTPC'], 'POWERGRID' => ['Power Grid'], 'ONGC' => ['ONGC'], 'COALINDIA' => ['Coal India'], 'BPCL' => ['BPCL'], 'IOC' => ['Indian Oil'],
            'TATASTEEL' => ['Tata Steel'], 'JSWSTEEL' => ['JSW Steel'], 'HINDALCO' => ['Hindalco'], 'VEDL' => ['Vedanta'],
            'ADANIENT' => ['Adani Enterprises'], 'ADANIPORTS' => ['Adani Ports'], 'ADANIGREEN' => ['Adani Green'],
            'ULTRACEMCO' => ['UltraTech'], 'GRASIM' => ['Grasim'], 'BHARTIARTL' => ['Bharti Airtel', 'Airtel'],
            'ETERNAL' => ['Eternal', 'Zomato'], 'SWIGGY' => ['Swiggy'], 'BEL' => ['Bharat Electronics'], 'HAL' => ['Hindustan Aeronautics', 'HAL'],
            'INDIGO' => ['IndiGo', 'InterGlobe'], 'TATAPOWER' => ['Tata Power'], 'DMART' => ['DMart', 'Avenue Supermarts'],
            'PAYTM' => ['Paytm'], 'NYKAA' => ['Nykaa'], 'IRCTC' => ['IRCTC'], 'DIXON' => ['Dixon'], 'PIIND' => ['PI Industries'],
        ],
    ],

    /*
     | Daily "next-day watch" e-mail (Mon-Fri at mail.at IST) to mail.to.
     | SMTP settings are the standard MAIL_* values in .env.
     */
    'mail' => [
        'enabled' => (bool) env('MARKET_MAIL_ENABLED', true),
        'to' => env('MARKET_MAIL_TO', env('MAIL_FROM_ADDRESS')),
        'at' => env('MARKET_MAIL_AT', '16:00'),
        'locale' => env('MARKET_MAIL_LOCALE', 'en'),
    ],

    /*
     | Short view track record: each pick is checked against the next trading
     | day's price at check_at (IST).
     */
    'outlook' => [
        'check_at' => env('MARKET_OUTLOOK_CHECK_AT', '15:00'),
    ],

    // Storage: today and yesterday keep every snapshot; older days are thinned
    // nightly (App\MarketData\SnapshotPruner) to the day's last state, what the
    // Backtest reads and 5-minute prices for the Results charts.
    'snapshots' => [
        'full_days' => (int) env('MARKET_SNAPSHOT_FULL_DAYS', 2),
        'slot_minutes' => 5,
    ],

    'backtest' => [
        'days' => 60,
        'times' => ['15:00', '15:20'],
        // Use the latest snapshot at or before the time, within this window.
        'window_minutes' => 10,
    ],
];
