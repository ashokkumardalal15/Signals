<?php

namespace Tests\Feature;

use App\Mail\NextDayWatchMail;
use App\MarketData\WatchMailer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class WatchMailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['market.force_provider' => 'fake', 'market.mail.to' => 'owner@example.test', 'market.mail.locale' => 'en']);
    }

    public function test_mail_is_built_from_fresh_data_and_sent(): void
    {
        Mail::fake();
        $r = app(WatchMailer::class)->send();

        $this->assertTrue($r['ok']);
        Mail::assertSent(NextDayWatchMail::class, function (NextDayWatchMail $m) {
            $html = $m->render();

            return $m->hasTo('owner@example.test')
                && str_contains($m->envelope()->subject, 'At a glance for')
                && str_contains($html, 'not a forecast') && str_contains($html, 'RELIANCE') && str_contains($html, 'DRREDDY')
                && str_contains($html, 'Long buildup') && str_contains($html, 'PCR') && str_contains($html, 'MPHASIS')
                && str_contains($html, 'INFY') && str_contains($html, '/watch')
                && str_contains($html, 'Likely range tomorrow') && str_contains($html, 'Stocks showing strength (long buildup)');
        });
        $this->assertTrue(Cache::get('watch_mail:last')['ok']);
    }

    public function test_mail_in_hindi(): void
    {
        config(['market.mail.locale' => 'hi']);
        Mail::fake();
        app(WatchMailer::class)->send();
        Mail::assertSent(NextDayWatchMail::class, fn ($m) => str_contains($m->render(), 'कल का अनुमान नहीं'));
    }

    public function test_failure_is_recorded_and_never_thrown(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 1]);
        $r = app(WatchMailer::class)->send();
        $this->assertFalse($r['ok']);
        $this->assertNotEmpty($r['error']);

        $this->signIn();
        $this->get('/watch?view=full')->assertOk()->assertSee('E-mail failed');
    }

    public function test_no_recipient(): void
    {
        config(['market.mail.to' => null]);
        $this->assertSame('No recipient: set MARKET_MAIL_TO in .env', app(WatchMailer::class)->send()['error']);
    }

    public function test_email_now_button(): void
    {
        Mail::fake();
        $this->signIn();
        $this->post('/watch/mail')->assertRedirect('/watch')->assertSessionHas('status', 'E-mail sent to owner@example.test.');
        Mail::assertSent(NextDayWatchMail::class);
        $this->get('/watch?view=full')->assertSee('E-mail last sent');
    }

    public function test_command(): void
    {
        Mail::fake();
        $this->artisan('market:mail-watch', ['--to' => 'other@example.test'])->expectsOutputToContain('other@example.test')->assertExitCode(0);
        Mail::assertSent(NextDayWatchMail::class, fn ($m) => $m->hasTo('other@example.test'));
    }
}
