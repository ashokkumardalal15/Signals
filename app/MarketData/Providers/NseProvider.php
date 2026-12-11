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
        'india_vix', 'fii_dii', 'gift_nifty', 'movers', 'oi_buildup', 'events', 'deals', 'activity',
    ];

    /** Price / open-interest combinations, as NSE and brokers name them. */
    public const BUILDUPS = ['long_buildup', 'short_buildup', 'short_covering', 'long_unwinding'];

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
            'movers' => $this->movers(),
            'oi_buildup' => $this->oiBuildup(),
            'events' => $this->events(),
            'deals' => $this->deals(),
            'activity' => $this->activity(),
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

    /** Today's top gainers / losers in NIFTY 50, Bank NIFTY and F&O stocks. */
    protected function movers(): array
    {
        $g = $this->get('api/live-analysis-variations', ['index' => 'gainers']);
        $l = $this->get('api/live-analysis-variations', ['index' => 'loosers']); // sic, NSE's spelling
        $n = (int) config('market.watch.top', 10);

        $out = [];
        foreach (['nifty' => 'NIFTY', 'banknifty' => 'BANKNIFTY', 'fno' => 'FOSec'] as $name => $group) {
            $out[$name] = [
                'gainers' => $this->moverRows($g[$group]['data'] ?? [])->filter(fn ($r) => ($r['change_pct'] ?? 0) > 0)
                    ->sortByDesc('change_pct')->take($n)->values()->all(),
                'losers' => $this->moverRows($l[$group]['data'] ?? [])->filter(fn ($r) => ($r['change_pct'] ?? 0) < 0)
                    ->sortBy('change_pct')->take($n)->values()->all(),
            ];
        }
        if (collect($out)->flatten(1)->filter()->isEmpty()) {
            throw new ProviderException('NSE gainers/losers were empty.');
        }

        return $out + ['exchange_time' => $g['NIFTY']['timestamp'] ?? $l['NIFTY']['timestamp'] ?? null];
    }

    protected function moverRows(array $rows): \Illuminate\Support\Collection
    {
        return collect($rows)->filter(fn ($r) => isset($r['symbol']))->map(fn ($r) => [
            'symbol' => (string) $r['symbol'],
            'ltp' => self::num($r['ltp'] ?? null),
            'prev_close' => self::num($r['prev_price'] ?? null),
            'open' => self::num($r['open_price'] ?? null),
            'high' => self::num($r['high_price'] ?? null),
            'low' => self::num($r['low_price'] ?? null),
            'change_pct' => self::num($r['perChange'] ?? $r['net_price'] ?? null),
            'turnover' => $r['turnover'] ?? null,
            'ca_ex_date' => ($r['ca_ex_dt'] ?? '-') !== '-' ? $r['ca_ex_dt'] : null,
            'ca_purpose' => ($r['ca_purpose'] ?? '-') !== '-' ? $r['ca_purpose'] : null,
        ]);
    }

    /**
     * Open-interest changes today: F&O stocks (OI spurts) joined with their
     * price change where NSE lists it, plus NIFTY / BANKNIFTY option
     * contracts with the biggest OI moves. Labels describe today only.
     */
    protected function oiBuildup(): array
    {
        $u = $this->get('api/live-analysis-oi-spurts-underlyings');
        $c = $this->get('api/live-analysis-oi-spurts-contracts');
        $n = (int) config('market.watch.top', 10);

        // Price change by symbol from the gainers/losers lists (shared raw cache).
        $price = [];
        try {
            foreach (['gainers', 'loosers'] as $t) {
                $v = $this->get('api/live-analysis-variations', ['index' => $t]);
                foreach (['allSec', 'FOSec', 'NIFTY', 'BANKNIFTY'] as $grp) {
                    foreach ((array) ($v[$grp]['data'] ?? []) as $r) {
                        if (isset($r['symbol'])) {
                            $price[$r['symbol']] ??= self::num($r['perChange'] ?? null);
                        }
                    }
                }
            }
        } catch (ProviderException) {
            // OI data is still useful without prices.
        }

        $indices = ['NIFTY', 'BANKNIFTY', 'FINNIFTY', 'MIDCPNIFTY', 'NIFTYNXT50'];
        $stocks = collect($u['data'] ?? [])->filter(fn ($r) => isset($r['symbol']) && ! in_array($r['symbol'], $indices, true))->map(function ($r) use ($price) {
            $oiChg = (int) ($r['changeInOI'] ?? 0);
            $pct = $price[$r['symbol']] ?? null;

            return [
                'symbol' => (string) $r['symbol'],
                'price' => self::num($r['underlyingValue'] ?? null),
                'change_pct' => $pct,
                'oi' => (int) ($r['latestOI'] ?? 0),
                'oi_change' => $oiChg,
                'oi_change_pct' => self::num($r['avgInOI'] ?? null),
                'buildup' => self::buildup($pct, $oiChg),
            ];
        });
        if ($stocks->isEmpty()) {
            throw new ProviderException('NSE OI spurts were empty.');
        }

        $contracts = collect($c['data'] ?? [])->flatMap(fn ($grp) => collect((array) $grp)->flatten(1))
            ->filter(fn ($r) => is_array($r) && in_array($r['symbol'] ?? null, ['NIFTY', 'BANKNIFTY'], true) && isset($r['strikePrice']))
            ->unique(fn ($r) => $r['identifier'] ?? json_encode($r))
            ->map(fn ($r) => [
                'symbol' => $r['symbol'],
                'expiry' => $r['expiryDate'] ?? null,
                'strike' => (float) $r['strikePrice'],
                'type' => str_starts_with((string) ($r['optionType'] ?? ''), 'P') ? 'PE' : 'CE',
                'ltp' => self::num($r['ltp'] ?? null),
                'change_pct' => self::num($r['pChange'] ?? null),
                'oi' => (int) ($r['latestOI'] ?? 0),
                'oi_change' => (int) ($r['changeInOI'] ?? 0),
                'oi_change_pct' => self::num($r['pChangeInOI'] ?? null),
                'volume' => (int) ($r['volume'] ?? 0),
                'underlying' => self::num($r['underlyingValue'] ?? null),
                'buildup' => self::buildup(self::num($r['pChange'] ?? null), (int) ($r['changeInOI'] ?? 0)),
            ]);
        $per = (int) config('market.watch.options_per_group', 5);
        $options = [];
        foreach (['NIFTY', 'BANKNIFTY'] as $sym) {
            foreach (self::BUILDUPS as $b) {
                $options[$sym][$b] = $contracts->where('symbol', $sym)->where('buildup', $b)
                    ->sortByDesc(fn ($r) => abs($r['oi_change']))->take($per)->values()->all();
            }
        }

        return [
            'oi_up' => $stocks->where('oi_change', '>', 0)->sortByDesc('oi_change_pct')->take($n)->values()->all(),
            'oi_down' => $stocks->where('oi_change', '<', 0)->sortBy('oi_change_pct')->take($n)->values()->all(),
            'counts' => collect(self::BUILDUPS)->mapWithKeys(fn ($b) => [$b => $stocks->where('buildup', $b)->count()])->all(),
            // Every stock whose buildup is known (for the short view), and every F&O price (for next-day checks).
            'classified' => $stocks->whereNotNull('buildup')->sortByDesc(fn ($r) => abs((float) $r['oi_change_pct']))->values()->all(),
            'prices' => $stocks->filter(fn ($r) => $r['price'] !== null)->mapWithKeys(fn ($r) => [$r['symbol'] => $r['price']])->all(),
            'stocks_total' => $stocks->count(),
            'options' => $options,
            'exchange_time' => $u['timestamp'] ?? $c['timestamp'] ?? null,
        ];
    }

    /**
     * Runs each part on its own so one failing NSE endpoint does not hide
     * the others; throws only when every part failed.
     *
     * @param  array<string, callable>  $parts
     */
    protected function parts(array $parts, string $what): array
    {
        $out = [];
        $errors = [];
        foreach ($parts as $name => $fn) {
            try {
                $out[$name] = $fn();
            } catch (ProviderBlockedException $e) {
                throw $e;
            } catch (Throwable $e) {
                $out[$name] = null;
                $errors[] = $name.': '.$e->getMessage();
            }
        }
        if (count($errors) === count($parts)) {
            throw new ProviderException("NSE {$what} unavailable: ".implode('; ', $errors));
        }

        return $out + ['partial_errors' => $errors];
    }

    /** Upcoming results / board meetings and recent ex-dates (corporate actions). */
    protected function events(): array
    {
        $today = now(config('market.timezone'))->startOfDay();
        $upcoming = fn ($rows) => collect($rows)->filter(fn ($r) => ($r['dt'] ?? null) && $r['dt']->gte($today));

        $out = $this->parts([
            'calendar' => fn () => $upcoming(collect($this->get('api/event-calendar'))->filter(fn ($r) => is_array($r) && isset($r['symbol']))->map(fn ($r) => [
                'symbol' => (string) $r['symbol'], 'company' => $r['company'] ?? null, 'purpose' => trim((string) ($r['purpose'] ?? '')),
                'date' => $r['date'] ?? null, 'dt' => $this->date((string) ($r['date'] ?? '')),
            ]))->all(),
            'board' => fn () => $upcoming(collect($this->get('api/corporate-board-meetings', ['index' => 'equities']))->filter(fn ($r) => is_array($r) && isset($r['bm_symbol']))->map(fn ($r) => [
                'symbol' => (string) $r['bm_symbol'], 'company' => $r['sm_name'] ?? null,
                'purpose' => \Illuminate\Support\Str::limit(trim((string) ($r['bm_desc'] ?? $r['bm_purpose'] ?? '')), 160),
                'date' => $r['bm_date'] ?? null, 'dt' => $this->date((string) ($r['bm_date'] ?? '')),
            ]))->all(),
            'actions' => fn () => collect($this->get('api/corporates-corporateActions', ['index' => 'equities']))->filter(fn ($r) => is_array($r) && isset($r['symbol']))->map(fn ($r) => [
                'symbol' => (string) $r['symbol'], 'company' => $r['comp'] ?? null, 'purpose' => trim((string) ($r['subject'] ?? '')),
                'date' => $r['exDate'] ?? null, 'record_date' => ($r['recDate'] ?? '-') !== '-' ? $r['recDate'] : null,
            ])->take(25)->values()->all(),
        ], 'events');

        // One list of upcoming events, earliest first, without duplicates.
        $out['upcoming'] = collect(array_merge($out['calendar'] ?? [], $out['board'] ?? []))
            ->unique(fn ($r) => $r['symbol'].'|'.$r['date'])
            ->sortBy(fn ($r) => $r['dt']->timestamp)->take(30)
            ->map(fn ($r) => \Illuminate\Support\Arr::except($r, 'dt'))->values()->all();
        unset($out['calendar'], $out['board']);

        return $out + ['exchange_time' => now(config('market.timezone'))->format('d-M-Y H:i:s')];
    }

    /** Bulk, block and short-selling deals reported for the last session. */
    protected function deals(): array
    {
        $raw = $this->get('api/snapshot-capital-market-largedeal');
        $n = (int) config('market.watch.top', 10);
        $map = fn ($rows) => collect((array) $rows)->filter(fn ($r) => is_array($r) && isset($r['symbol']))->map(function ($r) {
            $qty = (int) str_replace(',', '', (string) ($r['qty'] ?? 0));
            $price = self::num($r['watp'] ?? null);

            return [
                'symbol' => (string) $r['symbol'], 'name' => $r['name'] ?? null, 'client' => ($r['clientName'] ?? '-') !== '-' ? $r['clientName'] : null,
                'side' => strtoupper((string) ($r['buySell'] ?? '')) ?: null, 'qty' => $qty, 'price' => $price,
                'value_cr' => $price !== null ? round($qty * $price / 1e7, 2) : null,
            ];
        });

        $out = [];
        foreach (['bulk' => 'BULK_DEALS_DATA', 'block' => 'BLOCK_DEALS_DATA', 'short' => 'SHORT_DEALS_DATA'] as $k => $field) {
            $rows = $map($raw[$field] ?? []);
            $out[$k] = [
                'count' => $rows->count(),
                'top' => $rows->sortByDesc(fn ($r) => $r['value_cr'] ?? $r['qty'] / 1e9)->take($n)->values()->all(),
            ];
        }
        if (array_sum(array_column($out, 'count')) === 0 && ! isset($raw['as_on_date'])) {
            throw new ProviderException('NSE large-deal snapshot was empty.');
        }

        return $out + ['date' => $raw['as_on_date'] ?? null, 'exchange_time' => $raw['as_on_date'] ?? null];
    }

    /** Whole-market activity today: breadth, 52-week highs/lows, volume spurts, most active, price bands. */
    protected function activity(): array
    {
        $n = (int) config('market.watch.top', 10);
        $hl = fn ($raw) => [
            'count' => count((array) ($raw['data'] ?? [])),
            'top' => collect((array) ($raw['data'] ?? []))->filter(fn ($r) => is_array($r) && isset($r['symbol']))
                ->sortByDesc(fn ($r) => abs((float) self::num($r['pChange'] ?? 0)))->take($n)->map(fn ($r) => [
                    'symbol' => (string) $r['symbol'], 'company' => $r['comapnyName'] ?? $r['companyName'] ?? null,
                    'ltp' => self::num($r['ltp'] ?? null), 'change_pct' => self::num($r['pChange'] ?? null), 'level' => self::num($r['new52WHL'] ?? null),
                ])->values()->all(),
            'time' => $raw['timestamp'] ?? null,
        ];

        $out = $this->parts([
            'breadth' => function () {
                $c = $this->get('api/live-analysis-advance')['advance']['count'] ?? null;
                if (! is_array($c)) {
                    throw new ProviderException('no counts');
                }

                return ['advances' => (int) ($c['Advances'] ?? 0), 'declines' => (int) ($c['Declines'] ?? 0),
                    'unchanged' => (int) ($c['Unchange'] ?? 0), 'total' => (int) ($c['Total'] ?? 0)];
            },
            'high52' => fn () => $hl($this->get('api/live-analysis-data-52weekhighstock')),
            'low52' => fn () => $hl($this->get('api/live-analysis-data-52weeklowstock')),
            'volume' => fn () => collect((array) ($this->get('api/live-analysis-volume-gainers')['data'] ?? []))
                ->filter(fn ($r) => is_array($r) && isset($r['symbol']) && (self::crore($r['turnover'] ?? null) ?? 0) >= (float) config('market.watch.min_turnover_cr', 5))
                ->sortByDesc(fn ($r) => (float) self::num($r['week1volChange'] ?? 0))->take($n)->map(fn ($r) => [
                    'symbol' => (string) $r['symbol'], 'company' => $r['companyName'] ?? null, 'ltp' => self::num($r['ltp'] ?? null),
                    'change_pct' => self::num($r['pChange'] ?? null), 'volume' => $r['volume'] ?? null, 'times_avg' => self::num($r['week1volChange'] ?? null),
                    'turnover' => $r['turnover'] ?? null,
                ])->values()->all(),
            'value' => fn () => collect((array) ($this->get('api/live-analysis-most-active-securities', ['index' => 'value'])['data'] ?? []))->filter(fn ($r) => is_array($r) && isset($r['symbol']))
                ->take($n)->map(fn ($r) => [
                    'symbol' => (string) $r['symbol'], 'ltp' => self::num($r['lastPrice'] ?? null), 'change_pct' => self::num($r['pChange'] ?? null),
                    'value_cr' => ($v = self::num($r['totalTradedValuecsv'] ?? null)) !== null ? round($v / 1e7, 2) : null,
                ])->values()->all(),
            'bands' => function () use ($n) {
                $raw = $this->get('api/live-analysis-price-band-hitter');
                $rows = fn ($side) => collect((array) ($raw[$side]['SecGtr20']['data'] ?? $raw[$side]['AllSec']['data'] ?? []))
                    ->filter(fn ($r) => is_array($r) && isset($r['symbol']))->take($n)->map(fn ($r) => [
                        'symbol' => (string) $r['symbol'], 'ltp' => self::num($r['ltp'] ?? null), 'change_pct' => self::num($r['pChange'] ?? null),
                        'band' => self::num($r['priceBand'] ?? null),
                    ])->values()->all();

                return ['upper_count' => (int) ($raw['count']['UPPER'] ?? 0), 'lower_count' => (int) ($raw['count']['LOWER'] ?? 0),
                    'upper' => $rows('upper'), 'lower' => $rows('lower')];
            },
        ], 'market activity');

        return $out + ['exchange_time' => $out['high52']['time'] ?? null];
    }

    /** "1,335.89 Cr" / "24.06 L" / "5,000" (rupees) as crores. */
    public static function crore(mixed $v): ?float
    {
        if (! is_string($v) || ! preg_match('/^\s*([\d,.]+)\s*(Cr|L|K)?\s*$/i', $v, $m)) {
            return is_numeric($v) ? (float) $v / 1e7 : null;
        }
        $n = (float) str_replace(',', '', $m[1]);

        return match (strtoupper($m[2] ?? '')) {
            'CR' => $n, 'L' => $n / 100, 'K' => $n / 1e4, default => $n / 1e7,
        };
    }

    /** Price up + OI up = long buildup, price down + OI up = short buildup, etc. Null when unknown. */
    public static function buildup(?float $changePct, int $oiChange): ?string
    {
        if ($changePct === null || $oiChange === 0 || $changePct == 0.0) {
            return null;
        }

        return match (true) {
            $changePct > 0 && $oiChange > 0 => 'long_buildup',
            $changePct < 0 && $oiChange > 0 => 'short_buildup',
            $changePct > 0 => 'short_covering',
            default => 'long_unwinding',
        };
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
