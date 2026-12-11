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
            'movers' => $this->movers($time),
            'oi_buildup' => $this->oiBuildup($time),
            'events' => [
                'upcoming' => [
                    ['symbol' => 'INFY', 'company' => 'Infosys Limited', 'purpose' => 'Financial Results', 'date' => \App\MarketData\TradingCalendar::nextTradingDay()->format('d-M-Y')],
                    ['symbol' => 'PFOCUS', 'company' => 'Prime Focus Limited', 'purpose' => 'Bonus', 'date' => now()->addDays(5)->format('d-M-Y')],
                ],
                'actions' => [['symbol' => 'PATANJALI', 'company' => 'Patanjali Foods Limited', 'purpose' => 'Interim Dividend - Rs 1.25 Per Share', 'date' => now()->format('d-M-Y'), 'record_date' => null]],
                'partial_errors' => [], 'exchange_time' => $time,
            ],
            'deals' => [
                'bulk' => ['count' => 2, 'top' => [['symbol' => 'MPHASIS', 'name' => 'MphasiS Limited', 'client' => 'BCP TOPCO IX PTE. LTD.', 'side' => 'SELL', 'qty' => 22630244, 'price' => 2450.1, 'value_cr' => 5544.64]]],
                'block' => ['count' => 1, 'top' => [['symbol' => 'ENCUBE', 'name' => 'Encube', 'client' => 'XYZ FUND', 'side' => 'BUY', 'qty' => 906268, 'price' => 970.29, 'value_cr' => 87.93]]],
                'short' => ['count' => 1, 'top' => [['symbol' => 'SAIL', 'name' => 'SAIL', 'client' => null, 'side' => null, 'qty' => 757522, 'price' => null, 'value_cr' => null]]],
                'date' => now()->subDay()->format('d-M-Y'), 'exchange_time' => now()->subDay()->format('d-M-Y'),
            ],
            'activity' => [
                'breadth' => ['advances' => 1574, 'declines' => 1973, 'unchanged' => 119, 'total' => 3666],
                'high52' => ['count' => 72, 'top' => [['symbol' => 'AARTIDRUGS', 'company' => 'Aarti Drugs', 'ltp' => 542.6, 'change_pct' => 1.65, 'level' => 556.15]], 'time' => $time],
                'low52' => ['count' => 115, 'top' => [['symbol' => 'LOWCO', 'company' => 'Low Co', 'ltp' => 50.1, 'change_pct' => -3.2, 'level' => 49.5]], 'time' => $time],
                'volume' => [['symbol' => 'BANCOINDIA', 'company' => 'Banco Products', 'ltp' => 801.7, 'change_pct' => 15.26, 'volume' => '170.08 L', 'times_avg' => 101.4, 'turnover' => '1,335.89 Cr']],
                'value' => [['symbol' => 'SWIGGY', 'ltp' => 216.3, 'change_pct' => 12.2, 'value_cr' => 4355.55]],
                'bands' => ['upper_count' => 62, 'lower_count' => 77, 'upper' => [['symbol' => 'EMUDHRA', 'ltp' => 561.9, 'change_pct' => 4.46, 'band' => 5.0]], 'lower' => []],
                'partial_errors' => [], 'exchange_time' => $time,
            ],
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

    protected function movers(string $time): array
    {
        $row = fn (string $sym, float $pct, float $prev) => ['symbol' => $sym, 'ltp' => round($prev * (1 + $pct / 100), 2), 'prev_close' => $prev,
            'open' => $prev, 'high' => round($prev * (1 + max($pct, 0.2) / 100), 2), 'low' => round($prev * (1 + min($pct, -0.2) / 100), 2),
            'change_pct' => $pct, 'turnover' => '120.50 Cr', 'ca_ex_date' => null, 'ca_purpose' => null];
        $g = ['RELIANCE' => 2.4, 'INFY' => 1.9, 'TCS' => 1.5, 'ITC' => 1.1, 'LT' => 0.8];
        $l = ['DRREDDY' => -2.7, 'CIPLA' => -1.6, 'TITAN' => -1.2, 'MARUTI' => -0.9, 'NTPC' => -0.4];
        $bg = ['AXISBANK' => 1.7, 'SBIN' => 1.2, 'HDFCBANK' => 0.6];
        $bl = ['KOTAKBANK' => -1.1, 'INDUSINDBK' => -0.7];
        $mk = fn (array $a) => collect($a)->map(fn ($p, $s) => $row($s, $p, 1000 + crc32($s) % 3000))->values()->all();
        $out = ['nifty' => ['gainers' => $mk($g), 'losers' => $mk($l)], 'banknifty' => ['gainers' => $mk($bg), 'losers' => $mk($bl)],
            'fno' => ['gainers' => $mk($g + $bg), 'losers' => $mk($l + $bl)], 'exchange_time' => $time];
        $out['nifty']['gainers'][0]['ca_ex_date'] = now()->addDay()->format('d-M-Y');
        $out['nifty']['gainers'][0]['ca_purpose'] = 'Dividend - Rs 5 Per Share';

        return $out;
    }

    protected function oiBuildup(string $time): array
    {
        $s = fn (string $sym, ?float $pct, int $chg, float $chgPct) => ['symbol' => $sym, 'price' => 1000.0 + crc32($sym) % 3000, 'change_pct' => $pct,
            'oi' => 50000, 'oi_change' => $chg, 'oi_change_pct' => $chgPct, 'buildup' => NseProvider::buildup($pct, $chg)];
        $o = fn (string $sym, float $k, string $t, float $pct, int $chg) => ['symbol' => $sym, 'expiry' => '15-Dec-2026', 'strike' => $k, 'type' => $t,
            'ltp' => 120.5, 'change_pct' => $pct, 'oi' => 140000, 'oi_change' => $chg, 'oi_change_pct' => round($chg / 1400, 2), 'volume' => 500000,
            'underlying' => 25680.0, 'buildup' => NseProvider::buildup($pct, $chg)];
        $options = [];
        foreach (['NIFTY' => 25700, 'BANKNIFTY' => 63600] as $sym => $atm) {
            $options[$sym] = [
                'long_buildup' => [$o($sym, $atm + 100, 'CE', 12.5, 35000)],
                'short_buildup' => [$o($sym, $atm - 100, 'PE', -18.2, 42000)],
                'short_covering' => [$o($sym, $atm, 'PE', 6.1, -21000)],
                'long_unwinding' => [$o($sym, $atm + 300, 'CE', -40.3, -30000)],
            ];
        }

        $classified = [$s('RELIANCE', 2.4, 9000, 18.5), $s('DRREDDY', -2.7, 7000, 14.2), $s('INFY', 1.9, -6000, -11.4),
            $s('TITAN', -1.2, -3000, -6.3), $s('AXISBANK', 1.7, 3000, 6.2), $s('CIPLA', -1.6, 2500, 5.1), $s('ITC', 0.2, 2000, 4.0)];

        return [
            'classified' => $classified,
            'prices' => collect($classified)->mapWithKeys(fn ($r) => [$r['symbol'] => $r['price']])->all() + ['PIIND' => 1390.0],
            'oi_up' => [$s('RELIANCE', 2.4, 9000, 18.5), $s('DRREDDY', -2.7, 7000, 14.2), $s('PIIND', null, 4000, 9.1)],
            'oi_down' => [$s('INFY', 1.9, -6000, -11.4), $s('TITAN', -1.2, -3000, -6.3)],
            'counts' => ['long_buildup' => 1, 'short_buildup' => 1, 'short_covering' => 1, 'long_unwinding' => 1],
            'stocks_total' => 5,
            'options' => $options,
            'exchange_time' => $time,
        ];
    }

    protected function quote(string $sym, string $name, float $price, float $prev): array
    {
        return ['symbol' => $sym, 'name' => $name, 'price' => $price, 'prev_close' => $prev,
            'change' => round($price - $prev, 4), 'change_pct' => round(($price - $prev) / $prev * 100, 2),
            'currency' => null, 'market_time' => now(config('market.timezone'))->toIso8601String()];
    }
}
