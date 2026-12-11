<?php

namespace App\MarketData\Providers;

use App\MarketData\Exceptions\ProviderException;
use Carbon\Carbon;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Throwable;

/**
 * Global cues (US / Asian indices, crude, USD/INR, ...) from Yahoo Finance's
 * public chart endpoint. Unofficial and best-effort, like NSE. Read-only.
 * Symbols are configured in config/market.php (yahoo.*).
 */
class YahooFinanceProvider extends HttpProvider
{
    public const KEYS = ['us_markets', 'asia_markets', 'commodities_fx'];

    public function name(): string
    {
        return 'yahoo';
    }

    public function supports(string $key): bool
    {
        return in_array($key, self::KEYS, true);
    }

    public function fetch(string $key): array
    {
        if (! $this->supports($key)) {
            throw new ProviderException("Yahoo does not provide '{$key}'.");
        }
        $this->assertUp();

        $symbols = config("market.yahoo.{$key}", []);
        $base = config('market.yahoo.base_url');

        try {
            $responses = $this->http()->pool(fn (Pool $pool) => collect($symbols)
                ->keys()
                ->map(fn ($sym) => $pool->as($sym)
                    ->withUserAgent(config('market.http.user_agent'))
                    ->connectTimeout(config('market.http.connect_timeout'))
                    ->timeout(config('market.http.timeout'))
                    ->get($base.'/v8/finance/chart/'.rawurlencode($sym), ['range' => '5d', 'interval' => '1d']))
                ->all());
        } catch (Throwable $e) {
            throw new ProviderException('Yahoo request failed: '.$e->getMessage(), 0, $e);
        }

        $items = [];
        $errors = [];
        foreach ($symbols as $sym => $label) {
            $res = $responses[$sym] ?? null;
            if (! $res instanceof Response) {
                $errors[] = "{$sym}: unreachable";
                $items[] = ['symbol' => $sym, 'name' => $label, 'error' => 'unreachable'];

                continue;
            }
            if (! $res->successful()) {
                $errors[] = "{$sym}: HTTP {$res->status()}";
                $items[] = ['symbol' => $sym, 'name' => $label, 'error' => "HTTP {$res->status()}"];

                continue;
            }
            $items[] = $this->parse($sym, $label, (array) $res->json());
        }

        if (count($errors) === count($symbols)) {
            if (collect($errors)->every(fn ($e) => str_contains($e, 'unreachable'))) {
                $this->markDown('Yahoo Finance unreachable', 60);
            }
            throw new ProviderException('Yahoo returned no usable quotes ('.implode(', ', $errors).').');
        }

        return ['items' => $items];
    }

    protected function parse(string $sym, string $label, array $json): array
    {
        $result = $json['chart']['result'][0] ?? null;
        $meta = $result['meta'] ?? null;
        if (! $meta || ! isset($meta['regularMarketPrice'])) {
            return ['symbol' => $sym, 'name' => $label, 'error' => 'no data'];
        }

        $price = (float) $meta['regularMarketPrice'];
        $tz = $meta['exchangeTimezoneName'] ?? 'UTC';
        $marketTime = isset($meta['regularMarketTime']) ? Carbon::createFromTimestamp($meta['regularMarketTime'], $tz) : null;

        // Daily bars: the previous close is the last bar dated before the
        // current session.
        $closes = $result['indicators']['quote'][0]['close'] ?? [];
        $stamps = $result['timestamp'] ?? [];
        $prev = null;
        for ($i = count($stamps) - 1; $i >= 0; $i--) {
            if (! isset($closes[$i])) {
                continue;
            }
            $barDate = Carbon::createFromTimestamp($stamps[$i], $tz)->toDateString();
            if ($marketTime === null || $barDate < $marketTime->toDateString()) {
                $prev = (float) $closes[$i];
                break;
            }
        }
        $prev ??= isset($meta['chartPreviousClose']) ? (float) $meta['chartPreviousClose'] : null;

        return [
            'symbol' => $sym,
            'name' => $label,
            'price' => round($price, 4),
            'prev_close' => $prev !== null ? round($prev, 4) : null,
            'change' => $prev ? round($price - $prev, 4) : null,
            'change_pct' => $prev ? round(($price - $prev) / $prev * 100, 2) : null,
            'currency' => $meta['currency'] ?? null,
            'market_time' => $marketTime?->copy()->setTimezone(config('market.timezone'))->toIso8601String(),
        ];
    }
}
