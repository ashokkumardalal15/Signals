<?php

namespace Tests\Feature;

use App\Models\MarketSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private const KEYS = ['indices', 'futures_premium', 'option_chain_nifty', 'option_chain_banknifty', 'india_vix', 'fii_dii', 'gift_nifty', 'us_markets', 'asia_markets', 'commodities_fx'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
    }

    private function fakeYahoo(): void
    {
        Http::fake(['yahoo.test/*' => Http::response($this->yahooChart(7046.57, 7258.07))]);
    }

    public function test_dashboard_with_mocked_provider_renders_every_block(): void
    {
        config(['market.force_provider' => 'fake']);

        $this->get('/')->assertOk()->assertSee('Pre-market dashboard')->assertSee('Information only');

        foreach (self::KEYS as $key) {
            $this->get("/blocks/{$key}")
                ->assertOk()
                ->assertSee(config("market.labels.{$key}"))
                ->assertSee('Live')
                ->assertSee('Last updated');
        }

        $this->assertSame(count(self::KEYS), MarketSnapshot::where('source', 'fake')->count());

        // Second paint uses stored data: every block has a timestamp, nothing pending.
        $this->get('/')->assertOk()
            ->assertSee('Total call OI')->assertSee('PCR (OI)')->assertSee('Max call OI')
            ->assertSee('FII / FPI')->assertSee('S&amp;P 500', false)->assertSee('USD / INR')
            ->assertDontSee('data-needs-refresh="1" aria-busy', false);
    }

    public function test_option_chain_shows_change_since_previous_snapshot(): void
    {
        config(['market.force_provider' => 'fake']);
        MarketSnapshot::create(['captured_at' => now()->subMinutes(5), 'source' => 'fake', 'key' => 'option_chain_nifty', 'payload' => [
            'total_call_oi' => 100000, 'total_put_oi' => 100000, 'pcr' => 1.0,
        ]]);
        $this->travel(2)->minutes();

        $html = $this->get('/blocks/option_chain_nifty')->assertOk()->assertSee('Since previous snapshot')->getContent();
        $this->assertDoesNotMatchRegularExpression('/\(none yet\)/', $html);
    }

    public function test_dashboard_survives_nse_returning_403(): void
    {
        Http::fake([
            'nse.test/*' => Http::response('<html>Access Denied</html>', 403),
            'yahoo.test/*' => Http::response($this->yahooChart(7046.57, 7258.07)),
        ]);

        $this->get('/')->assertOk();

        $this->get('/blocks/option_chain_nifty')->assertOk()
            ->assertSee('Unavailable')->assertSee('HTTP 403')->assertSee('no stored data yet');

        // Blocked flag: other NSE blocks fail fast without new HTTP calls.
        $sent = count(Http::recorded());
        $this->get('/blocks/india_vix')->assertOk()->assertSee('cooling down');
        $this->assertSame($sent, count(Http::recorded()));

        // Non-NSE blocks still work.
        $this->get('/blocks/us_markets')->assertOk()->assertSee('Live')->assertSee('7,046.57');

        $this->assertSame(0, MarketSnapshot::where('source', 'nse')->count());
    }

    public function test_nse_failure_falls_back_to_last_stored_snapshot_marked_stale(): void
    {
        MarketSnapshot::create([
            'captured_at' => now()->subHour(), 'source' => 'nse', 'key' => 'india_vix',
            'payload' => ['name' => 'INDIA VIX', 'last' => 13.37, 'change' => 0.1, 'change_pct' => 0.75, 'open' => 13.2, 'high' => 13.5, 'low' => 13.1, 'prev_close' => 13.27],
        ]);
        Http::fake(['nse.test/*' => Http::response('denied', 403)]);

        $this->get('/blocks/india_vix')->assertOk()
            ->assertSee('Stale')->assertSee('13.37')->assertSee('showing last stored data');

        $this->get('/')->assertOk()->assertSee('13.37')->assertSee('Stale');
    }

    public function test_dashboard_survives_nse_timeout(): void
    {
        Http::fake(['nse.test/*' => fn () => throw new ConnectionException('cURL error 28: timed out')]);
        $this->get('/blocks/gift_nifty')->assertOk()->assertSee('NSE unreachable');
        $this->get('/')->assertOk();
    }

    public function test_dashboard_survives_nse_bot_check_page(): void
    {
        Http::fake(['nse.test/*' => Http::response('<html>Please enable JavaScript</html>', 200)]);
        $this->get('/blocks/fii_dii')->assertOk()->assertSee('non-JSON');
        $this->get('/')->assertOk();
    }

    public function test_unknown_block_is_404(): void
    {
        $this->get('/blocks/nope')->assertNotFound();
    }

    public function test_first_paint_does_not_call_upstream_sources(): void
    {
        $this->get('/')->assertOk()->assertSee('data-needs-refresh="1" aria-busy', false);
        Http::assertNothingSent();
    }
}
