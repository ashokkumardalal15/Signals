# Market Signals Dashboard

Personal, **read-only** pre-market dashboard for NIFTY 50 and Bank NIFTY (Phase 1: information only).

- It never places, modifies or cancels orders. There is no broker order code at all.
- It shows raw signals and a personal journal. It does **not** generate buy/sell recommendations.

Stack: Laravel 13 (latest; runs on PHP 8.3–8.5), MySQL 8, Blade + plain CSS (no Node build), installable as a PWA.

## What's inside

| Page | What it shows |
|---|---|
| **Dashboard** `/` | Indian indices & breadth, GIFT Nifty & market status, India VIX, NIFTY/BANKNIFTY futures premium vs spot, NIFTY & BANKNIFTY option chain (total call/put OI, PCR, max-OI strikes, max pain, OI change since the previous snapshot and since the previous close, OI-by-strike around ATM), FII/DII provisional, US markets (S&P 500, Nasdaq, Dow), Asian markets, crude / USD-INR / DXY / gold / US 10Y. Every block shows its source and a "last updated" timestamp. |
| **Journal** `/journal` | List + create form. You write the decision note; the signals are auto-filled from the latest stored snapshots; you type the next-day result later. Notes only. |
| **Backtest** `/backtest` | For each past date: signal values at 15:00 and 15:20 next to the next trading day's NIFTY open and close change. |

Login is a single account (no roles, no registration).

**Languages:** English and Hinglish. Use the **EN | Hinglish** switch in the top bar (also on the login page). The choice is remembered in the session and a cookie. Hinglish strings are in `lang/hinglish.json`; to change a translation, edit the right-hand side there.

## Setup (Windows + WAMP)

```bash
cd C:\wamp64\www\market-signals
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
   $app = 'C:\wamp64\www\market-signals'
   # disable_functions stops Symfony Console from spawning "stty" / "mode CON" (cmd popups) in this windowless process
   $args      = "-d disable_functions=shell_exec,exec,system,passthru,proc_open,popen `"$app\artisan`" market:tick"
   $action    = New-ScheduledTaskAction -Execute $php -Argument $args -WorkingDirectory $app
   $trigger   = New-ScheduledTaskTrigger -Once -At (Get-Date).Date -RepetitionInterval (New-TimeSpan -Minutes 1)
   $settings  = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -StartWhenAvailable -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 5)
   $principal = New-ScheduledTaskPrincipal -UserId "$env:USERDOMAIN\$env:USERNAME" -LogonType Interactive -RunLevel Limited
   Register-ScheduledTask -TaskPath '\MarketSignals\' -TaskName 'Scheduler Tick' -Action $action -Trigger $trigger -Settings $settings -Principal $principal -Force
   ```
   It runs while you are logged in to Windows. To pause it, run `Disable-ScheduledTask -TaskPath '\MarketSignals\' -TaskName 'Scheduler Tick'`; to remove it, use `Unregister-ScheduledTask` with the same arguments. If you upgrade PHP, update the `php-win.exe` path.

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
   ```

## Schedule

| What | When (IST) | Blocks |
|---|---|---|
| Intraday | every minute, 09:15–15:30, trading days | indices, futures_premium, option_chain_nifty, option_chain_banknifty, india_vix, gift_nifty, commodities_fx |
| After close | daily at `MARKET_FII_DII_AT` (default 18:30), trading days | fii_dii, us_markets, asia_markets |
| Holiday sync | Mondays 08:00 | NSE trading holidays |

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

### Data sources (swappable)

All sources implement `App\MarketData\Contracts\MarketDataProvider` (`name()`, `supports($key)`, `fetch($key)`). `config/market.php` maps each block to an ordered provider chain; the first provider that supports the block and answers wins.

| Provider | Blocks | Notes |
|---|---|---|
| `NseProvider` | indices, futures premium, option chains, VIX, FII/DII, GIFT Nifty | Public website JSON, unofficial. Gets session cookies from the home page, caches raw responses for 20 s, and treats 401/403, HTML bot pages, redirects and timeouts as failures. A cool-down flag makes the other NSE blocks fail fast instead of each waiting on a timeout. |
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

`database/sql/market_signals.sql` is a full dump to restore on another machine: the schema of every table, plus the data of `market_snapshots`, `trade_journal` and `migrations`. The data of `users`, `sessions`, `cache` and `jobs` is left out (private or temporary), so create the login afterwards with `php artisan db:seed`.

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
  ('2026_12_11_000002_create_trade_journal_table', 1);
```

The snapshot table grows by roughly 2,600 rows per trading day (7 blocks × 375 minutes). Prune old rows when you no longer need them, for example:

```sql
DELETE FROM market_snapshots WHERE captured_at < NOW() - INTERVAL 180 DAY;
```
