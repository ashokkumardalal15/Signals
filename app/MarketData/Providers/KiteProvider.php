<?php

namespace App\MarketData\Providers;

use App\MarketData\Exceptions\ProviderException;
use Illuminate\Http\Client\ConnectionException;

/**
 * Zerodha Kite Connect stub - READ-ONLY market quotes.
 *
 * Reads KITE_API_KEY / KITE_API_SECRET / KITE_ACCESS_TOKEN from .env. It
 * only calls GET /quote. It deliberately has no order, GTT, position or
 * login-flow code: this app never places, modifies or cancels orders.
 *
 * When keys are missing, supports() is false and the next provider in the
 * chain (NSE) is used.
 */
class KiteProvider extends HttpProvider
{
    public const KEYS = ['futures_premium', 'india_vix'];

    public function name(): string
    {
        return 'kite';
    }

    public function isConfigured(): bool
    {
        $c = config('market.kite');

        return filled($c['api_key']) && filled($c['api_secret']) && filled($c['access_token']);
    }

    public function supports(string $key): bool
    {
        if (! $this->isConfigured() || ! in_array($key, self::KEYS, true)) {
            return false;
        }

        return $key !== 'futures_premium'
            || (filled(config('market.kite.nifty_future')) && filled(config('market.kite.banknifty_future')));
    }

    public function fetch(string $key): array
    {
        if (! $this->supports($key)) {
            throw new ProviderException("Kite is not configured for '{$key}'.");
        }

        if ($key === 'india_vix') {
            $q = $this->quote(['NSE:INDIA VIX']);
            $v = $q['NSE:INDIA VIX'] ?? throw new ProviderException('Kite returned no INDIA VIX quote.');
            $prev = $v['ohlc']['close'] ?? null;

            return [
                'name' => 'INDIA VIX',
                'last' => (float) $v['last_price'],
                'change' => $prev ? round($v['last_price'] - $prev, 2) : null,
                'change_pct' => $prev ? round(($v['last_price'] - $prev) / $prev * 100, 2) : null,
                'open' => $v['ohlc']['open'] ?? null,
                'high' => $v['ohlc']['high'] ?? null,
                'low' => $v['ohlc']['low'] ?? null,
                'prev_close' => $prev,
                'exchange_time' => $v['timestamp'] ?? null,
            ];
        }

        $pairs = [
            'nifty' => ['NSE:NIFTY 50', config('market.kite.nifty_future')],
            'banknifty' => ['NSE:NIFTY BANK', config('market.kite.banknifty_future')],
        ];
        $q = $this->quote(array_merge(...array_values($pairs)));
        $out = [];
        foreach ($pairs as $name => [$spotSym, $futSym]) {
            $spot = $q[$spotSym]['last_price'] ?? null;
            $fut = $q[$futSym]['last_price'] ?? null;
            if ($spot === null || $fut === null) {
                throw new ProviderException("Kite quote missing for {$name}.");
            }
            $c = [
                'expiry' => $futSym,
                'future' => (float) $fut,
                'premium' => round($fut - $spot, 2),
                'premium_pct' => round(($fut - $spot) / $spot * 100, 3),
                'open_interest' => (int) ($q[$futSym]['oi'] ?? 0),
            ];
            $out[$name] = ['spot' => (float) $spot, 'contracts' => [$c]] + $c;
        }

        return $out + ['exchange_time' => now()->toDateTimeString()];
    }

    /** GET /quote - the only Kite endpoint this app calls. */
    protected function quote(array $instruments): array
    {
        $this->assertUp();
        $c = config('market.kite');

        try {
            $res = $this->http()
                ->withHeaders([
                    'X-Kite-Version' => '3',
                    'Authorization' => 'token '.$c['api_key'].':'.$c['access_token'],
                ])
                // Kite expects repeated ?i=..&i=.. parameters.
                ->get($c['base_url'].'/quote?'.implode('&', array_map(fn ($i) => 'i='.rawurlencode($i), $instruments)));
        } catch (ConnectionException $e) {
            throw new ProviderException('Kite unreachable: '.$e->getMessage(), 0, $e);
        }

        if (in_array($res->status(), [401, 403], true)) {
            $this->markDown('Kite rejected the access token (it expires daily)', 600);
            throw new ProviderException('Kite rejected the access token (HTTP '.$res->status().').');
        }
        if (! $res->successful() || ($res->json('status') !== 'success')) {
            throw new ProviderException('Kite quote failed (HTTP '.$res->status().').');
        }

        return (array) $res->json('data');
    }
}
