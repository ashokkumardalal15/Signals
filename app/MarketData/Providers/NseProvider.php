<?php

namespace App\MarketData\Providers;

use App\MarketData\Exceptions\ProviderBlockedException;
use App\MarketData\Exceptions\ProviderException;
use App\MarketData\OptionChainSummary;
use Carbon\Carbon;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Public NSE website data. Unofficial and unreliable: NSE sits behind
 * Akamai and may answer 401/403, redirect to an HTML page, or change its
 * JSON. Every such case becomes a ProviderException; the caller falls back
 * to the last stored snapshot. Read-only.
 */
class NseProvider extends HttpProvider
{
    public const KEYS = [
        'indices', 'futures_premium', 'option_chain_nifty', 'option_chain_banknifty',
        'india_vix', 'fii_dii', 'gift_nifty',
    ];

    public function name(): string
    {
        return 'nse';
    }

    public function supports(string $key): bool
    {
        return in_array($key, self::KEYS, true);
    }

    public function fetch(string $key): array
    {
        return match ($key) {
            'indices' => $this->indices(),
            'india_vix' => $this->indiaVix(),
            'futures_premium' => $this->futuresPremium(),
            'option_chain_nifty' => $this->optionChain('NIFTY'),
            'option_chain_banknifty' => $this->optionChain('BANKNIFTY'),
            'fii_dii' => $this->fiiDii(),
            'gift_nifty' => $this->giftNifty(),
            default => throw new ProviderException("NSE does not provide '{$key}'."),
        };
    }

    // ---------------------------------------------------------------- blocks

    protected function indices(): array
    {
        $raw = $this->get('api/allIndices');
        $rows = collect($raw['data'] ?? [])->keyBy('index');
        if ($rows->isEmpty()) {
            throw new ProviderException('NSE allIndices returned no rows.');
        }

        $pick = fn (array $names) => collect($names)
            ->filter(fn ($n) => $rows->has($n))
            ->map(fn ($n) => $this->indexRow($rows[$n]))
            ->values()->all();

        $sectors = collect($pick(config('market.nse.sector_indices')))
            ->sortByDesc('change_pct')->values()->all();

        return [
            'key_indices' => $pick(config('market.nse.key_indices')),
            'sectors' => $sectors,
            // Top-level advances/declines in allIndices sum across every index,
            // so breadth comes from the NIFTY 500 constituents instead.
            'breadth' => [
                'universe' => $rows->has('NIFTY 500') ? 'NIFTY 500' : 'NIFTY 50',
                'advances' => (int) ($rows['NIFTY 500']['advances'] ?? $rows['NIFTY 50']['advances'] ?? 0),
                'declines' => (int) ($rows['NIFTY 500']['declines'] ?? $rows['NIFTY 50']['declines'] ?? 0),
                'unchanged' => (int) ($rows['NIFTY 500']['unchanged'] ?? $rows['NIFTY 50']['unchanged'] ?? 0),
            ],
            'exchange_time' => $raw['timestamp'] ?? null,
        ];
    }

    protected function indiaVix(): array
    {
        $raw = $this->get('api/allIndices');
        $row = collect($raw['data'] ?? [])->firstWhere('index', 'INDIA VIX');
        if (! $row) {
            throw new ProviderException('INDIA VIX not found in NSE allIndices.');
        }

        return $this->indexRow($row) + ['exchange_time' => $raw['timestamp'] ?? null];
    }

    protected function futuresPremium(): array
    {
        $out = [];
        $time = null;
        foreach (['nifty' => 'nse50_fut', 'banknifty' => 'nifty_bank_fut'] as $name => $index) {
            $raw = $this->get('api/liveEquity-derivatives', ['index' => $index]);
            $time = $raw['timestamp'] ?? $time;
            $contracts = collect($raw['data'] ?? [])
                ->where('instrumentType', 'FUTIDX')
                ->sortBy(fn ($r) => $this->date($r['expiryDate'] ?? '')?->timestamp ?? PHP_INT_MAX)
                ->values();
            if ($contracts->isEmpty()) {
                throw new ProviderException("No futures rows for {$name}.");
            }

            $out[$name] = [
                'spot' => self::num($contracts[0]['underlyingValue'] ?? null),
                'contracts' => $contracts->take(3)->map(function ($c) {
                    $spot = self::num($c['underlyingValue'] ?? null);
                    $fut = self::num($c['lastPrice'] ?? null);

                    return [
                        'expiry' => $c['expiryDate'] ?? null,
                        'future' => $fut,
                        'premium' => ($spot !== null && $fut !== null) ? round($fut - $spot, 2) : null,
                        'premium_pct' => ($spot && $fut !== null) ? round(($fut - $spot) / $spot * 100, 3) : null,
                        'change_pct' => self::num($c['pChange'] ?? null),
                        'open_interest' => (int) ($c['openInterest'] ?? 0),
                        'volume' => (int) ($c['volume'] ?? 0),
                    ];
                })->all(),
            ];
            $near = $out[$name]['contracts'][0];
            $out[$name] += ['future' => $near['future'], 'expiry' => $near['expiry'], 'premium' => $near['premium'], 'premium_pct' => $near['premium_pct']];
        }

        return $out + ['exchange_time' => $time];
    }

    protected function optionChain(string $symbol): array
    {
        $info = $this->get('api/option-chain-contract-info', ['symbol' => $symbol]);
        $today = now(config('market.timezone'))->startOfDay();
        $expiry = collect($info['expiryDates'] ?? [])
            ->filter(fn ($d) => ($dt = $this->date($d)) && $dt->gte($today))
            ->sortBy(fn ($d) => $this->date($d)->timestamp)
            ->first();
        if (! $expiry) {
            throw new ProviderException("No upcoming expiry for {$symbol}.");
        }

        $raw = $this->get('api/option-chain-v3', ['type' => 'Indices', 'symbol' => $symbol, 'expiry' => $expiry]);
        $records = $raw['records'] ?? [];
        $underlying = self::num($records['underlyingValue'] ?? null);
        if (empty($records['data']) || $underlying === null) {
            throw new ProviderException("Empty option chain for {$symbol}.");
        }

        $rows = array_map(fn ($r) => [
            'strike' => (float) ($r['strikePrice'] ?? 0),
            'ce_oi' => (int) ($r['CE']['openInterest'] ?? 0),
            'pe_oi' => (int) ($r['PE']['openInterest'] ?? 0),
            'ce_chg_oi' => (int) ($r['CE']['changeinOpenInterest'] ?? 0),
            'pe_chg_oi' => (int) ($r['PE']['changeinOpenInterest'] ?? 0),
            'ce_ltp' => self::num($r['CE']['lastPrice'] ?? null),
            'pe_ltp' => self::num($r['PE']['lastPrice'] ?? null),
            'ce_iv' => self::num($r['CE']['impliedVolatility'] ?? null),
            'pe_iv' => self::num($r['PE']['impliedVolatility'] ?? null),
            'ce_vol' => (int) ($r['CE']['totalTradedVolume'] ?? 0),
            'pe_vol' => (int) ($r['PE']['totalTradedVolume'] ?? 0),
        ], $records['data']);

        return OptionChainSummary::build(
            $symbol, $expiry, $underlying, $rows,
            (int) config('market.nse.strikes_around_atm', 8),
            $records['timestamp'] ?? null,
        );
    }

    protected function fiiDii(): array
    {
        $raw = $this->get('api/fiidiiTradeReact');
        $out = ['date' => null];
        foreach ((array) $raw as $row) {
            $cat = strtoupper((string) ($row['category'] ?? ''));
            $slot = str_starts_with($cat, 'FII') ? 'fii' : (str_starts_with($cat, 'DII') ? 'dii' : null);
            if (! $slot) {
                continue;
            }
            $out[$slot] = [
                'buy' => self::num($row['buyValue'] ?? null),
                'sell' => self::num($row['sellValue'] ?? null),
                'net' => self::num($row['netValue'] ?? null),
            ];
            $out['date'] = $row['date'] ?? $out['date'];
        }
        if (! isset($out['fii']) && ! isset($out['dii'])) {
            throw new ProviderException('NSE FII/DII response had no FII or DII rows.');
        }

        return $out;
    }

    protected function giftNifty(): array
    {
        $raw = $this->get('api/marketStatus');
        $g = $raw['giftnifty'] ?? null;
        if (! is_array($g)) {
            throw new ProviderException('GIFT Nifty not present in NSE marketStatus.');
        }

        return [
            'last' => self::num($g['LASTPRICE'] ?? null),
            'change' => self::num($g['DAYCHANGE'] ?? null),
            'change_pct' => self::num($g['PERCHANGE'] ?? null),
            'expiry' => $g['EXPIRYDATE'] ?? null,
            'contracts_traded' => (int) ($g['CONTRACTSTRADED'] ?? 0),
            'exchange_time' => $g['TIMESTMP'] ?? null,
            'markets' => collect($raw['marketState'] ?? [])
                ->filter(fn ($m) => isset($m['market'], $m['marketStatus']))
                ->map(fn ($m) => [
                    'market' => $m['market'],
                    'status' => $m['marketStatus'],
                    'message' => $m['marketStatusMessage'] ?? null,
                    'trade_date' => $m['tradeDate'] ?? null,
                ])->values()->all(),
        ];
    }

    /**
     * Official NSE trading holidays (equity + F&O segments) as
     * [['date' => 'Y-m-d', 'day' => 'Monday', 'description' => '...'], ...].
     */
    public function tradingHolidays(): array
    {
        $raw = $this->get('api/holiday-master', ['type' => 'trading']);
        $out = [];
        foreach (['CM', 'FO'] as $segment) {
            foreach ((array) ($raw[$segment] ?? []) as $h) {
                $date = $this->date((string) ($h['tradingDate'] ?? ''));
                if ($date) {
                    $out[$date->toDateString()] = [
                        'date' => $date->toDateString(),
                        'day' => $h['weekDay'] ?? $date->format('l'),
                        'description' => trim((string) ($h['description'] ?? '')),
                    ];
                }
            }
        }
        if ($out === []) {
            throw new ProviderException('NSE holiday list was empty.');
        }
        ksort($out);

        return array_values($out);
    }

    // ------------------------------------------------------------- transport

    /**
     * GET a JSON endpoint, sharing one raw response between blocks for a few
     * seconds (allIndices feeds both "indices" and "india_vix").
     */
    protected function get(string $path, array $query = []): array
    {
        $this->assertUp();

        $cacheKey = 'nse:raw:'.md5($path.'?'.http_build_query($query));
        $hit = Cache::get($cacheKey);
        if (is_array($hit)) {
            return $hit;
        }

        $data = $this->request($path, $query, true);
        Cache::put($cacheKey, $data, (int) config('market.nse.raw_ttl', 20));

        return $data;
    }

    protected function request(string $path, array $query, bool $mayRefreshCookies): array
    {
        $base = config('market.nse.base_url');
        $jar = $this->cookieJar();

        try {
            $response = $this->http()
                ->withOptions(['cookies' => $jar])
                ->withHeaders(['Referer' => $base.'/'])
                ->get($base.'/'.ltrim($path, '/'), $query);
        } catch (ConnectionException $e) {
            $this->markDown('NSE unreachable', 60);
            throw new ProviderException('NSE unreachable: '.$e->getMessage(), 0, $e);
        } catch (Throwable $e) {
            throw new ProviderException('NSE request failed: '.$e->getMessage(), 0, $e);
        }

        Cache::put('nse:cookies', ['jar' => $jar->toArray()], (int) config('market.nse.cookie_ttl', 240));

        $status = $response->status();
        if (in_array($status, [401, 403], true)) {
            if ($mayRefreshCookies) {
                Cache::forget('nse:cookies');

                return $this->request($path, $query, false);
            }
            $this->block("NSE refused the request (HTTP {$status})");
        }
        if (! $response->successful()) {
            throw new ProviderException("NSE returned HTTP {$status} for /{$path}.");
        }

        $json = $response->json();
        if (! is_array($json)) {
            $this->block('NSE returned a non-JSON page (bot check or maintenance)');
        }

        return $json;
    }

    /** NSE needs the cookies its home page sets before the API answers. */
    protected function cookieJar(): CookieJar
    {
        $stored = Cache::get('nse:cookies');
        if (is_array($stored) && isset($stored['jar'])) {
            return new CookieJar(false, $stored['jar']);
        }

        $jar = new CookieJar;
        try {
            $home = $this->http()
                ->accept('text/html,application/xhtml+xml')
                ->withOptions(['cookies' => $jar])
                ->get(config('market.nse.base_url').'/');
        } catch (ConnectionException $e) {
            $this->markDown('NSE unreachable', 60);
            throw new ProviderException('NSE unreachable: '.$e->getMessage(), 0, $e);
        }

        if (in_array($home->status(), [401, 403], true)) {
            $this->block("NSE home page refused the session (HTTP {$home->status()})");
        }

        return $jar;
    }

    /** @return never */
    protected function block(string $reason): never
    {
        Cache::forget('nse:cookies');
        $this->markDown($reason, (int) config('market.nse.blocked_ttl', 300));

        throw new ProviderBlockedException($reason.'.');
    }

    protected function indexRow(array $r): array
    {
        return [
            'name' => $r['index'] ?? null,
            'last' => self::num($r['last'] ?? null),
            'change' => self::num($r['variation'] ?? null),
            'change_pct' => self::num($r['percentChange'] ?? null),
            'open' => self::num($r['open'] ?? null),
            'high' => self::num($r['high'] ?? null),
            'low' => self::num($r['low'] ?? null),
            'prev_close' => self::num($r['previousClose'] ?? null),
            'year_high' => self::num($r['yearHigh'] ?? null),
            'year_low' => self::num($r['yearLow'] ?? null),
            'pe' => self::num($r['pe'] ?? null),
            'advances' => isset($r['advances']) ? (int) $r['advances'] : null,
            'declines' => isset($r['declines']) ? (int) $r['declines'] : null,
        ];
    }

    protected function date(string $value): ?Carbon
    {
        try {
            return Carbon::createFromFormat('!d-M-Y', $value, config('market.timezone'));
        } catch (Throwable) {
            return null;
        }
    }
}
