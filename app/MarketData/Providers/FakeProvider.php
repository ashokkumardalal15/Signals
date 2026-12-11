<?php

namespace App\MarketData\Providers;

use App\MarketData\Contracts\MarketDataProvider;
use App\MarketData\OptionChainSummary;

/**
 * Mock data for local development and tests (MARKET_FORCE_PROVIDER=fake).
 * Values move slightly every minute so "change since previous snapshot"
 * has something to show. Never touches the network.
 */
class FakeProvider implements MarketDataProvider
{
    public function name(): string
    {
        return 'fake';
    }

    public function supports(string $key): bool
    {
        return array_key_exists($key, config('market.sources'));
    }

    public function fetch(string $key): array
    {
        mt_srand(crc32($key.now()->format('YmdHi')));
        $j = fn (float $v, float $pct = 0.3) => round($v * (1 + (mt_rand(-1000, 1000) / 1000) * $pct / 100), 2);
        $time = now(config('market.timezone'))->format('d-M-Y H:i:s');

        return match ($key) {
            'indices' => [
                'key_indices' => [
                    $this->idx('NIFTY 50', $j(25680), 25719.45),
                    $this->idx('NIFTY BANK', $j(63590), 63869.55),
                    $this->idx('NIFTY FINANCIAL SERVICES', $j(27110), 27150.2),
                    $this->idx('NIFTY NEXT 50', $j(68200), 68010.0),
                    $this->idx('NIFTY MIDCAP 100', $j(59300), 59120.5),
                    $this->idx('NIFTY SMALLCAP 100', $j(18750), 18802.3),
                ],
                'sectors' => collect(['NIFTY IT' => 37200, 'NIFTY AUTO' => 26100, 'NIFTY FMCG' => 55400, 'NIFTY PHARMA' => 22800, 'NIFTY METAL' => 9900, 'NIFTY REALTY' => 940])
                    ->map(fn ($prev, $n) => $this->idx($n, $j($prev, 1.2), $prev))->sortByDesc('change_pct')->values()->all(),
                'breadth' => ['universe' => 'NIFTY 500', 'advances' => 250 + mt_rand(-60, 60), 'declines' => 240 + mt_rand(-60, 60), 'unchanged' => 10],
                'exchange_time' => $time,
            ],
            'india_vix' => $this->idx('INDIA VIX', $j(14.9, 3), 14.52) + ['exchange_time' => $time],
            'futures_premium' => [
                'nifty' => $this->fut($j(25680), 85 + mt_rand(-15, 15), '29-Dec-2026'),
                'banknifty' => $this->fut($j(63590), 250 + mt_rand(-40, 40), '29-Dec-2026'),
                'exchange_time' => $time,
            ],
            'option_chain_nifty' => $this->chain('NIFTY', $j(25680), 50, '15-Dec-2026', $time),
            'option_chain_banknifty' => $this->chain('BANKNIFTY', $j(63590), 100, '29-Dec-2026', $time),
            'fii_dii' => [
                'date' => now(config('market.timezone'))->subDay()->format('d-M-Y'),
                'fii' => ['buy' => 19896.43, 'sell' => 14910.87, 'net' => 4985.56],
                'dii' => ['buy' => 18962.28, 'sell' => 15017.89, 'net' => 3944.39],
            ],
            'gift_nifty' => [
                'last' => $j(25760), 'change' => 80.5, 'change_pct' => 0.31, 'expiry' => '29-Dec-2026',
                'contracts_traded' => 21854, 'exchange_time' => $time,
                'markets' => [
                    ['market' => 'Capital Market', 'status' => 'Open', 'message' => 'Normal Market is Open', 'trade_date' => $time],
                    ['market' => 'Currency', 'status' => 'Open', 'message' => 'Market is Open', 'trade_date' => $time],
                    ['market' => 'Commodity', 'status' => 'Open', 'message' => 'Market is Open', 'trade_date' => $time],
                ],
            ],
            'us_markets' => ['items' => [
                $this->quote('^GSPC', 'S&P 500', $j(7046.57), 7258.07),
                $this->quote('^IXIC', 'Nasdaq Composite', $j(23410.2), 24180.9),
                $this->quote('^DJI', 'Dow Jones', $j(46890.1), 47612.4),
            ]],
            'asia_markets' => ['items' => [
                $this->quote('^N225', 'Nikkei 225', $j(49800), 50120),
                $this->quote('^HSI', 'Hang Seng', $j(25950), 25810),
                $this->quote('000001.SS', 'Shanghai Composite', $j(3910), 3902),
                $this->quote('^KS11', 'KOSPI', $j(4050), 4072),
            ]],
            'commodities_fx' => ['items' => [
                $this->quote('BZ=F', 'Brent Crude ($)', $j(63.4, 1), 63.9),
                $this->quote('CL=F', 'WTI Crude ($)', $j(59.8, 1), 60.1),
                $this->quote('INR=X', 'USD / INR', $j(92.8, 0.1), 92.7),
                $this->quote('DX-Y.NYB', 'Dollar Index', $j(99.1, 0.2), 99.0),
                $this->quote('GC=F', 'Gold ($/oz)', $j(4210, 0.5), 4198),
                $this->quote('^TNX', 'US 10Y Yield (%)', $j(4.12, 1), 4.15),
            ]],
            default => [],
        };
    }

    protected function idx(string $name, float $last, float $prev): array
    {
        return [
            'name' => $name, 'last' => $last, 'change' => round($last - $prev, 2),
            'change_pct' => round(($last - $prev) / $prev * 100, 2),
            'open' => $prev, 'high' => max($last, $prev) * 1.002, 'low' => min($last, $prev) * 0.998,
            'prev_close' => $prev, 'year_high' => round($prev * 1.08, 2), 'year_low' => round($prev * 0.85, 2),
            'pe' => 21.0, 'advances' => null, 'declines' => null,
        ];
    }

    protected function fut(float $spot, float $premium, string $expiry): array
    {
        $c = ['expiry' => $expiry, 'future' => round($spot + $premium, 2), 'premium' => round($premium, 2),
            'premium_pct' => round($premium / $spot * 100, 3), 'change_pct' => -0.2, 'open_interest' => 179676, 'volume' => 1289860];

        return ['spot' => $spot, 'contracts' => [$c]] + $c;
    }

    protected function chain(string $symbol, float $spot, int $step, string $expiry, string $time): array
    {
        $atm = round($spot / $step) * $step;
        $rows = [];
        for ($k = $atm - 20 * $step; $k <= $atm + 20 * $step; $k += $step) {
            $d = ($k - $atm) / $step;
            $rows[] = [
                'strike' => (float) $k,
                'ce_oi' => (int) (($d >= 0 ? 120000 / (1 + abs($d - 4) * 0.4) : 30000 / (1 + abs($d))) * (1 + mt_rand(0, 100) / 500)),
                'pe_oi' => (int) (($d <= 0 ? 110000 / (1 + abs($d + 4) * 0.4) : 25000 / (1 + abs($d))) * (1 + mt_rand(0, 100) / 500)),
                'ce_chg_oi' => mt_rand(-8000, 15000), 'pe_chg_oi' => mt_rand(-8000, 15000),
                'ce_ltp' => round(max(1, ($atm - $k) + 120 - $d * 8), 2), 'pe_ltp' => round(max(1, ($k - $atm) + 110 + $d * 8), 2),
                'ce_iv' => 12 + abs($d) * 0.3, 'pe_iv' => 13 + abs($d) * 0.35,
                'ce_vol' => mt_rand(1000, 900000), 'pe_vol' => mt_rand(1000, 900000),
            ];
        }

        return OptionChainSummary::build($symbol, $expiry, $spot, $rows, (int) config('market.nse.strikes_around_atm', 8), $time);
    }

    protected function quote(string $sym, string $name, float $price, float $prev): array
    {
        return ['symbol' => $sym, 'name' => $name, 'price' => $price, 'prev_close' => $prev,
            'change' => round($price - $prev, 4), 'change_pct' => round(($price - $prev) / $prev * 100, 2),
            'currency' => null, 'market_time' => now(config('market.timezone'))->toIso8601String()];
    }
}
