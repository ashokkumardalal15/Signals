<?php

namespace Tests\Feature;

use App\Models\MarketSnapshot;
use App\Models\TradeJournal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JournalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
    }

    public function test_journal_page_loads_empty(): void
    {
        $this->get('/journal')->assertOk()->assertSee('Decision journal')->assertSee('No entries yet')->assertSee('No snapshots stored yet');
    }

    public function test_entry_auto_fills_signals_from_latest_snapshots(): void
    {
        MarketSnapshot::create(['captured_at' => now()->subMinutes(10), 'source' => 'nse', 'key' => 'option_chain_nifty', 'payload' => ['pcr' => 0.5]]);
        MarketSnapshot::create(['captured_at' => now()->subMinute(), 'source' => 'nse', 'key' => 'option_chain_nifty', 'payload' => ['pcr' => 0.854, 'max_call_oi_strike' => 26000, 'max_put_oi_strike' => 25500]]);
        MarketSnapshot::create(['captured_at' => now()->subMinute(), 'source' => 'nse', 'key' => 'india_vix', 'payload' => ['last' => 14.94]]);

        $this->get('/journal')->assertOk()->assertSee('NIFTY PCR')->assertSee('0.85');

        $this->post('/journal', ['entry_date' => '2026-12-11', 'decision_note' => 'Watching 26000 call OI.'])
            ->assertRedirect('/journal');

        $e = TradeJournal::sole();
        $this->assertSame(0.854, $e->signals['nifty_pcr']);
        $this->assertSame(14.94, $e->signals['india_vix']);
        $this->assertEquals(26000, $e->signals['nifty_max_call_oi']);
        $this->assertNotNull($e->signals_as_of);

        $this->get('/journal')->assertSee('Watching 26000 call OI.')->assertSee('11 Dec 2026');
    }

    public function test_next_day_result_is_entered_manually(): void
    {
        $e = TradeJournal::create(['entry_date' => '2026-12-10', 'decision_note' => 'Note']);

        $this->patch("/journal/{$e->id}/result", ['next_day_result' => 'NIFTY opened +0.3%'])->assertRedirect('/journal');

        $this->assertSame('NIFTY opened +0.3%', $e->fresh()->next_day_result);
    }

    public function test_validation(): void
    {
        $this->post('/journal', ['entry_date' => 'x', 'decision_note' => ''])->assertSessionHasErrors(['entry_date', 'decision_note']);
        $this->assertSame(0, TradeJournal::count());
    }
}
