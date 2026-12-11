# Signals

Personal, **read-only** pre-market dashboard for NIFTY 50 and Bank NIFTY (Phase 1: information only).

- It never places, modifies or cancels orders. There is no broker order code at all.
- It shows raw signals and a personal journal. It does **not** generate buy/sell recommendations.

Stack: Laravel 13 (latest; runs on PHP 8.3–8.5), MySQL 8, Blade + plain CSS (no Node build), installable as a PWA.

## What's inside

| Page | What it shows |
|---|---|
| **Dashboard** `/` | Indian indices & breadth, GIFT Nifty & market status, India VIX, NIFTY/BANKNIFTY futures premium vs spot, NIFTY & BANKNIFTY option chain (total call/put OI, PCR, max-OI strikes, max pain, OI change since the previous snapshot and since the previous close, OI-by-strike around ATM), FII/DII provisional, US markets (S&P 500, Nasdaq, Dow), Asian markets, crude / USD-INR / DXY / gold / US 10Y. Every block shows its source and a "last updated" timestamp. |
| **Next day** `/watch` (short view) | "Kal: kya umeed hai". **NIFTY and BANKNIFTY:** likely range for the next day (spot ± spot × ATM implied volatility ÷ √252, about 2 in 3 days close inside it), range till expiry (spot ± ATM straddle), support / resistance (strikes with the most put / call OI), max pain, PCR and what traders usually read from it, and whether more put or call OI was added today. **Stocks:** F&O stocks with long buildup (price ≥ +0.5 % and OI ≥ +3 % today) and short buildup (price ≤ −0.5 % and OI ≥ +3 %), up to 10 each, strongest OI change first, with where the price closed in its day range. Each list shows its own **track record**: every trading day after the close (15:35, again 18:40) the lists and ranges are saved in `watch_picks` and scored against the next trading day's close (stock up-list: closed higher; down-list: closed lower; index: closed inside the range). Shown as an expectation, not a guarantee; no buy/sell advice. |
| **Results** `/results` | How the short view turned out, for 1 week / 2 weeks / 4 weeks / 3 months / 6 months / 1 year. Each reading is checked at **15:00 on the next trading day** (`MARKET_OUTLOOK_CHECK_AT`) against the close of the day it was made: strength (long buildup) is right if the stock is higher, weakness (short buildup) if it is lower, an index range if the index is inside it. Per list: right / total, average and total move in the expected direction (≈ ₹ on ₹10,000 per reading, before costs), average win / loss, best / worst, the average move at next open vs 15:00 vs next close (which exit time worked), the move against NIFTY, and stocks that closed near the day's high (low) vs the rest. Per index: inside the range, support held, resistance held, above / below. Day by day: every reading with pick-day close, next open, day high / low up to 15:00, price at 15:00, move, ✓ / ✗ and **why** (NIFTY moved with / against, gap up / down at the open, moved the right way but did not hold till 3 pm, went against first then recovered, the stock's buildup the next day; for indices: inside / above / below the range, support / resistance held or broke). Prices come from the minute snapshots stored during the next day. Charts (tabs: right % · gain / loss · running total · by stock; line or bar view; table view below) and one-line KPI tiles sit at the top; detailed numbers and older days are folded. Hover or tap a name (▸) for its price chart through that session (09:15–15:30, 5-minute points from the stored snapshots, line = pick-day close, 15:00 check marked) with its prices and reasons. |
| **Live panel** (top of Next day and Results) | The latest saved lists followed through their next session: each stock against its pick-day close and each index against its likely range, green = moving as expected, red = against, ✓ / ✗ on every tile; colours start light at 09:15 and get darker towards 15:00, then freeze at 15:00 (`/watch/live`, refreshed every minute from stored data, no NSE call). Before 09:15 the saved lists are shown without colours. Hover or tap a tile for its chart. |
| **Next day** `/watch?view=full` (full details) | Today's facts to review before the next trading day, **not a forecast**. At a glance (next trading day, NIFTY/Bank NIFTY, GIFT Nifty vs NIFTY, VIX, FII/DII, NSE advances/declines, S&P 500/Nasdaq, Brent, USD/INR, NIFTY & BANKNIFTY PCR / max pain / max call & put OI / expiry, board meetings on the next day). Then: top 10 gainers & losers in NIFTY 50, Bank NIFTY and F&O stocks (with ex-dates in the next 7 days); open-interest buildup (F&O stocks with the biggest OI rise/fall, labelled long buildup / short buildup / short covering / long unwinding from today's price and OI change, and the NIFTY & BANKNIFTY option contracts with the biggest OI moves); both option chains and futures premium; Indian indices & breadth; whole-market activity (all-NSE advances/declines, new 52-week highs/lows, volume spurts vs the 1-week average with turnover ≥ ₹5 Cr, most traded by value, upper/lower circuits); global cues; upcoming board meetings/results and latest ex-dates; bulk, block and short deals of the last session; and stocks named in the last 24 h of market news. **E-mail now** sends the same summary by e-mail. |
| **Daily e-mail** | Starts with today's 3 pm result of the last saved readings (✓ / ✗, move, reason), then tomorrow's outlook.  Monday–Friday at 16:00 IST (`MARKET_MAIL_AT`) the Next-day summary is e-mailed to `MARKET_MAIL_TO` through the SMTP settings in `.env` (see below). Language: `MARKET_MAIL_LOCALE` (`en`, `hinglish` or `hi`). Data is refreshed just before sending. FII/DII provisional figures are published by NSE around 18:30, so the 16:00 e-mail shows the previous session's FII/DII. `php artisan market:mail-watch` sends it by hand. |
| **Journal** `/journal` | List + create form. You write the decision note; the signals are auto-filled from the latest stored snapshots; you type the next-day result later. Notes only. |
| **Backtest** `/backtest` | For each past date: signal values at 15:00 and 15:20 next to the next trading day's NIFTY open and close change. |
| **News** `/news` | Share-market headlines from around the world, fetched automatically every 10 minutes (every day) from public RSS feeds: Google News, Economic Times, Mint, Moneycontrol, CNBC and BBC. Market feeds are kept whole; world/business feeds only when a headline mentions a market keyword (Sensex, Nifty, stocks, RBI, Fed, crude, IPO…). Filter by India/Global or search. Only the headline, a short summary and a link to the publisher are stored; items older than 30 days are pruned. In **Hinglish** mode headlines and summaries are shown in Roman-script Hindi, and in **हिंदी** mode in Devanagari, with the original English headline below. They are machine-translated by Google Translate's public endpoint: only the public headline and summary text is sent, up to 60 items per run. If translation fails or is rate-limited, the English headline is shown and it retries later (pauses 30 min after a block; set `NEWS_TRANSLATE=false` to turn it off). Feeds, keywords and translation are set in `config/market.php` (`news`). |

Login is a single account (no roles, no registration).

**Languages:** English, Hinglish and Hindi (हिंदी). Use the **EN | Hinglish | हिंदी** switch in the top bar (also on the login page). The choice is remembered in the session and a cookie; the default is English. UI strings are in `lang/hinglish.json` and `lang/hi.json`; to change a translation, edit the right-hand side there. News headlines are machine-translated to both Hinglish and Hindi (see News).

## Setup (Windows + WAMP)

```bash
cd C:\wamp64\www\Signals
composer install
copy .env.example .env        # then edit .env (see below)
php artisan key:generate
```

1. **Database.** Create it (or run the SQL in [SQL schema](#sql-schema) instead of migrations):
   ```sql
   CREATE DATABASE market_signals CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
   In `.env`, set `DB_CONNECTION=mysql`, `DB_DATABASE=market_signals`, `DB_USERNAME`, `DB_PASSWORD`.
   ```bash
   php artisan migrate
   ```
   WAMP's MySQL defaults to MyISAM, so `config/database.php` forces `InnoDB` (override with `DB_ENGINE`).

2. **Login account.** Set `ADMIN_EMAIL` and `ADMIN_PASSWORD` in `.env`, then:
   ```bash
   php artisan db:seed
   ```
   This creates or updates the single user, with the password stored as a bcrypt hash. Re-run it after changing the password in `.env`.

3. **Run.**
   ```bash
   php artisan serve            # http://localhost:8000
   ```
   `php artisan serve` handles one request at a time on Windows. For faster parallel block loading, serve `public/` through WAMP's Apache, using a virtual host whose DocumentRoot is `C:/wamp64/www/market-signals/public`.

4. **Scheduler + queue** (needed for the 1-minute snapshots). `php artisan market:tick` runs the scheduler once and then processes the queued jobs. Run it every minute from Windows Task Scheduler with `php-win.exe`, which has no console window. The `-d disable_functions=...` flag matters: without it, Symfony Console runs `stty` and `mode CON` at startup to measure the terminal, and each of those flashes a cmd window on the desktop every minute. This PowerShell creates the task (`\MarketSignals\Scheduler Tick`):
   ```powershell
   $php = 'C:\wamp64\bin\php\php8.3.6\php-win.exe'
   $app = 'C:\wamp64\www\Signals'
   # disable_functions stops Symfony Console from spawning "stty" / "mode CON" (cmd popups) in this windowless process
   $args      = "-d disable_functions=shell_exec,exec,system,passthru,proc_open,popen `"$app\artisan`" market:tick"
   $action    = New-ScheduledTaskAction -Execute $php -Argument $args -WorkingDirectory $app
   $trigger   = New-ScheduledTaskTrigger -Once -At (Get-Date).Date -RepetitionInterval (New-TimeSpan -Minutes 1)
   $settings  = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -StartWhenAvailable -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 5)
   $principal = New-ScheduledTaskPrincipal -UserId "$env:USERDOMAIN\$env:USERNAME" -LogonType Interactive -RunLevel Limited
   Register-ScheduledTask -TaskPath '\Signals\' -TaskName 'Scheduler Tick' -Action $action -Trigger $trigger -Settings $settings -Principal $principal -Force
   ```
   It runs while you are logged in to Windows. To pause it, run `Disable-ScheduledTask -TaskPath '\Signals\' -TaskName 'Scheduler Tick'`; to remove it, use `Unregister-ScheduledTask` with the same arguments. If you upgrade PHP, update the `php-win.exe` path.

   Without Task Scheduler, run these in two terminals instead (not both at once):
   ```bash
   php artisan schedule:work
   php artisan queue:work --tries=1 --sleep=1
   ```

5. **Fetch once by hand** (optional):
   ```bash
   php artisan market:fetch                 # all blocks
   php artisan market:fetch option_chain_nifty
   php artisan market:holidays              # sync NSE holidays now
   php artisan market:news                  # fetch market news now
   php artisan market:mail-watch            # e-mail the Next-day summary now
   php artisan market:outlook               # score earlier short-view lists, save today's (after 15:30)
   ```

## Schedule

| What | When (IST) | Blocks |
|---|---|---|
| Pre-open | daily at `MARKET_PRE_OPEN_AT` (default 08:45), trading days | us_markets, asia_markets, gift_nifty, commodities_fx, events, deals |
| Intraday | every minute, 09:15–15:30, trading days | indices, futures_premium, option_chain_nifty, option_chain_banknifty, india_vix, gift_nifty, commodities_fx, movers, oi_buildup, activity |
| Snapshot thinning | 03:10 daily | keeps today and yesterday complete; older days keep each block's last state, the Backtest snapshots and 5-minute prices of listed stocks / NIFTY / BANKNIFTY (~20 MB a day → well under 1 MB). Manual: `php artisan market:prune-snapshots` |
| Results scoring | 15:05, trading days | checks the previous trading day's readings against the 15:00 prices (`watch_picks`) |
| Short-view track record | 15:35 and 18:40, trading days | refreshes closing data, scores the previous day's lists, saves today's (`watch_picks`) |
| Next-day e-mail | Monday–Friday at `MARKET_MAIL_AT` (default 16:00) | e-mails the short view + Next-day summary (in-process, no console window) |
| After close | daily at `MARKET_FII_DII_AT` (default 18:30), trading days | fii_dii, us_markets, asia_markets, events, deals |
| Holiday sync | Mondays 08:00 | NSE trading holidays |
| News | every 10 minutes, every day | market news (old items pruned daily at 03:00) |

Trading day = a weekday that is not an NSE trading holiday. `php artisan market:holidays` downloads the official list from NSE (`/api/holiday-master?type=trading`, equity + F&O segments) into `storage/app/nse-holidays.json`, and the schedule above repeats it every Monday, so next year's list arrives automatically once NSE publishes it. If a sync fails, the previous list is kept. To add a holiday by hand (for example a special closure announced at short notice), put it in `MARKET_HOLIDAYS` in `.env` as comma-separated `Y-m-d`.

Each run dispatches one queued `FetchMarketSnapshot` job per block. Every successful fetch is stored in `market_snapshots`.

## Configuration

Non-secret settings are in `config/market.php`; secrets and environment switches are in `.env`.

| `.env` key | Purpose |
|---|---|
| `MARKET_FORCE_PROVIDER` | Set to `fake` to serve every block from the mock provider (offline demo / testing). |
| `MARKET_CACHE_TTL` | Seconds a stored snapshot counts as fresh (default 60). |
| `MARKET_FAILURE_TTL` | Seconds a failed block is not retried (default 120); the last good snapshot is shown, marked **Stale**. |
| `MARKET_HTTP_CONNECT_TIMEOUT`, `MARKET_HTTP_TIMEOUT`, `MARKET_HTTP_RETRIES` | HTTP client timeouts; retries apply only to connection errors and 5xx. |
| `MARKET_HOLIDAYS` | Extra holidays added by hand (comma-separated `Y-m-d`); NSE's list is synced automatically. |
| `NSE_BASE_URL` | Default `https://www.nseindia.in` (`www.nseindia.com/api` currently redirects there). |
| `NSE_BLOCKED_TTL` | Cool-down after NSE answers 401/403 or a bot page (default 300 s). |
| `KITE_API_KEY`, `KITE_API_SECRET`, `KITE_ACCESS_TOKEN` | Zerodha Kite Connect, read-only quotes. |
| `KITE_NIFTY_FUTURE`, `KITE_BANKNIFTY_FUTURE` | Near-month futures, e.g. `NFO:NIFTY26DECFUT` (they change monthly). |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | SMTP for the daily e-mail. For Gmail: `smtp`, `smtp.gmail.com`, `587`, your address, and a 16-character **App Password** (Google Account → Security → 2-Step Verification → App passwords), not your normal password. |
| `MARKET_MAIL_TO`, `MARKET_MAIL_AT`, `MARKET_MAIL_LOCALE`, `MARKET_MAIL_ENABLED` | Daily e-mail recipient, time (IST, Mon–Fri), language, on/off. |
| `NEWS_TRANSLATE` | `false` turns off headline translation. |
| `MARKET_SNAPSHOT_FULL_DAYS` | Days kept with every snapshot before thinning (default `2` = today and yesterday). |
| `MARKET_OUTLOOK_CHECK_AT` | Time (IST) on the next trading day at which Results checks each reading (default `15:00`). |

### Data sources (swappable)

All sources implement `App\MarketData\Contracts\MarketDataProvider` (`name()`, `supports($key)`, `fetch($key)`). `config/market.php` maps each block to an ordered provider chain; the first provider that supports the block and answers wins.

| Provider | Blocks | Notes |
|---|---|---|
| `NseProvider` | indices, futures premium, option chains, VIX, FII/DII, GIFT Nifty, movers, OI buildup, market activity, events, deals | Public website JSON, unofficial. Gets session cookies from the home page, caches raw responses for 20 s, and treats 401/403, HTML bot pages, redirects and timeouts as failures. A cool-down flag makes the other NSE blocks fail fast instead of each waiting on a timeout. |
| `YahooFinanceProvider` | US & Asian indices, crude, USD/INR, DXY, gold, US 10Y | Public chart endpoint, unofficial; symbols are fetched in parallel. NSE does not publish these figures. |
| `KiteProvider` | futures premium, VIX | Stub. Calls only `GET /quote`. When keys are missing it reports "unsupported" and the chain falls back to NSE. |
| `FakeProvider` | all | Mock data, no network. |

**A failing source never breaks a page.** The service catches every provider error, logs it, and shows the last stored snapshot marked *Stale*, or *Unavailable* if none exists yet.

### Why it loads fast

- The dashboard's first paint reads only stored snapshots from MySQL and makes no upstream calls (about 0.1 s).
- Blocks older than `MARKET_CACHE_TTL` are then refreshed in parallel by the browser through `/blocks/{key}`, and only that card is re-rendered.
- Auto-refresh (every 60 s, on by default, toggle on the page) also updates cards in place, not the whole page.
- When the scheduler is running, snapshots are always fresh, so the page never waits on NSE.

## Mobile app (PWA)

The app ships a web manifest (`public/manifest.webmanifest`), a service worker (`public/sw.js`) and icons. The service worker exists only for installability: it does not intercept or cache any request. When the server is stopped, the browser shows its normal "can't reach this site" page, and other apps you later run on the same port are not affected. On phones, navigation moves to a bottom tab bar.

To install it, open the site in Chrome/Edge (Android) and choose **Install app**, or in Safari (iOS) choose **Share → Add to Home Screen**.

Browsers allow install only over **HTTPS** (or `http://localhost`). To use it on a phone, serve the app over HTTPS, for example with a WAMP SSL virtual host using a trusted certificate, or behind an HTTPS reverse proxy. Keep the login enabled if it is reachable from outside your PC.

## Tests

```bash
php artisan test
```

They use the MySQL database `market_signals_test`; create it first with the same `CREATE DATABASE` statement. All HTTP is faked (`Http::preventStrayRequests()`).

## Database dump

The repository holds code only; database dumps are not committed (`database/sql/*.sql` is in `.gitignore`). On a new machine, create the tables with `php artisan migrate` (or the SQL below). To move data between your own machines, make a dump locally:

```bash
mysqldump -u root market_signals market_snapshots trade_journal news_items watch_picks migrations > database/sql/market_signals.sql
```

It holds those tables only; `users`, `sessions`, `cache` and `jobs` stay out (private or temporary), so create the login afterwards with `php artisan db:seed`. Restore it on the other machine:

```bash
mysql -u root -e "CREATE DATABASE market_signals CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -u root market_signals < database/sql/market_signals.sql
php artisan db:seed
```

## SQL schema

These are the tables the app needs (Laravel's standard tables plus the two app tables), exported from MySQL 8.3. If you create the tables with this SQL instead of `php artisan migrate`, also run the `migrations` inserts at the end so Laravel knows they exist.

```sql
CREATE TABLE `users` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `remember_token` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `sessions` (
  `id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` text COLLATE utf8mb4_unicode_ci,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `last_activity` int NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sessions_user_id_index` (`user_id`),
  KEY `sessions_last_activity_index` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cache` (
  `key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` mediumtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `expiration` bigint NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cache_locks` (
  `key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `owner` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expiration` bigint NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_locks_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `attempts` smallint unsigned NOT NULL,
  `reserved_at` int unsigned DEFAULT NULL,
  `available_at` int unsigned NOT NULL,
  `created_at` int unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `job_batches` (
  `id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `total_jobs` int NOT NULL,
  `pending_jobs` int NOT NULL,
  `failed_jobs` int NOT NULL,
  `failed_job_ids` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `options` mediumtext COLLATE utf8mb4_unicode_ci,
  `cancelled_at` int DEFAULT NULL,
  `created_at` int NOT NULL,
  `finished_at` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `failed_jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `connection` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `queue` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `exception` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`),
  KEY `failed_jobs_connection_queue_failed_at_index` (`connection`,`queue`,`failed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every fetched block: timestamp, source, key, JSON payload.
CREATE TABLE `market_snapshots` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `captured_at` datetime NOT NULL,
  `source` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `key` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` json NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `market_snapshots_key_captured_at_index` (`key`,`captured_at`),
  KEY `market_snapshots_captured_at_index` (`captured_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Personal notes; signals auto-filled from the latest snapshots.
CREATE TABLE `trade_journal` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entry_date` date NOT NULL,
  `decision_note` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `signals` json DEFAULT NULL,
  `signals_as_of` datetime DEFAULT NULL,
  `next_day_result` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `trade_journal_entry_date_index` (`entry_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Share-market headlines from public RSS feeds.
CREATE TABLE `news_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `link_hash` char(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `title_hash` char(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `title_hinglish` varchar(700) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `title_hindi` varchar(700) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `link` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `source` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `feed` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `region` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL,
  `summary` varchar(400) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `summary_hinglish` varchar(600) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `summary_hindi` varchar(600) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `keywords` json DEFAULT NULL,
  `translate_tries` tinyint unsigned NOT NULL DEFAULT '0',
  `published_at` datetime NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `news_items_link_hash_unique` (`link_hash`),
  KEY `news_items_title_hash_index` (`title_hash`),
  KEY `news_items_published_at_index` (`published_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Short-view lists per day and how they did the next trading day.
CREATE TABLE `watch_picks` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `pick_date` date NOT NULL,
  `kind` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL,
  `symbol` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ref_price` decimal(14,2) DEFAULT NULL,
  `meta` json DEFAULT NULL,
  `next_date` date DEFAULT NULL,
  `next_open` decimal(14,2) DEFAULT NULL,
  `next_high` decimal(14,2) DEFAULT NULL,
  `next_low` decimal(14,2) DEFAULT NULL,
  `next_price` decimal(14,2) DEFAULT NULL,
  `price_time` varchar(5) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `next_change_pct` decimal(8,3) DEFAULT NULL,
  `next_close` decimal(14,2) DEFAULT NULL,
  `nifty_change_pct` decimal(8,3) DEFAULT NULL,
  `outcome` varchar(8) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `why` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `watch_picks_pick_date_kind_symbol_unique` (`pick_date`,`kind`,`symbol`),
  KEY `watch_picks_kind_outcome_index` (`kind`,`outcome`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Only if you used this SQL instead of `php artisan migrate`:
CREATE TABLE IF NOT EXISTS `migrations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `batch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `migrations` (`migration`, `batch`) VALUES
  ('0001_01_01_000000_create_users_table', 1),
  ('0001_01_01_000001_create_cache_table', 1),
  ('0001_01_01_000002_create_jobs_table', 1),
  ('2026_12_11_000001_create_market_snapshots_table', 1),
  ('2026_12_11_000002_create_trade_journal_table', 1),
  ('2026_12_11_000003_create_news_items_table', 1),
  ('2026_12_11_000004_add_hinglish_to_news_items_table', 1),
  ('2026_12_11_000005_add_hindi_to_news_items_table', 1),
  ('2026_12_11_000006_create_watch_picks_table', 1),
  ('2026_12_11_000007_add_details_to_watch_picks_table', 1);
```

If you already have the earlier tables, create `watch_picks` with the statement above and add its migration row:

```sql
INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_11_000006_create_watch_picks_table', 4);
```

If you created `watch_picks` before the Results page existed, add its new columns:

```sql
ALTER TABLE `watch_picks`
  ADD COLUMN `next_open` decimal(14,2) DEFAULT NULL AFTER `next_date`,
  ADD COLUMN `next_high` decimal(14,2) DEFAULT NULL AFTER `next_open`,
  ADD COLUMN `next_low` decimal(14,2) DEFAULT NULL AFTER `next_high`,
  ADD COLUMN `price_time` varchar(5) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `next_price`,
  ADD COLUMN `next_close` decimal(14,2) DEFAULT NULL AFTER `next_change_pct`,
  ADD COLUMN `nifty_change_pct` decimal(8,3) DEFAULT NULL AFTER `next_close`,
  ADD COLUMN `why` json DEFAULT NULL AFTER `outcome`;
INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_11_000007_add_details_to_watch_picks_table', 5);
```

If `news_items` already exists from an earlier version, add the Hinglish columns with:

```sql
ALTER TABLE `news_items`
  ADD COLUMN `title_hinglish` varchar(700) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `title`,
  ADD COLUMN `summary_hinglish` varchar(600) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `summary`,
  ADD COLUMN `translate_tries` tinyint unsigned NOT NULL DEFAULT '0' AFTER `keywords`;
INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_11_000004_add_hinglish_to_news_items_table', 2);
```

and then the Hindi columns:

```sql
ALTER TABLE `news_items`
  ADD COLUMN `title_hindi` varchar(700) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `title_hinglish`,
  ADD COLUMN `summary_hindi` varchar(600) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `summary_hinglish`;
INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_11_000005_add_hindi_to_news_items_table', 3);
```

The snapshot table grows by roughly 2,600 rows per trading day (7 blocks × 375 minutes). Prune old rows when you no longer need them, for example:

```sql
DELETE FROM market_snapshots WHERE captured_at < NOW() - INTERVAL 180 DAY;
```
