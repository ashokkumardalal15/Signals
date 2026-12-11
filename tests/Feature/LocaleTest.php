<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_language_is_english(): void
    {
        $this->get('/login')->assertOk()->assertSee('<html lang="en">', false)->assertSee('Sign in')->assertSee('Hinglish');
    }

    public function test_switch_to_hinglish_and_back(): void
    {
        // A fixed morning time, so snapshots made here never fall in the 15:00 / 15:20 backtest windows.
        $this->travelTo(\Carbon\Carbon::parse('2026-12-10 11:00', 'Asia/Kolkata'));
        $this->from('/login')->get('/locale/hinglish')->assertRedirect('/login')->assertCookie('locale', 'hinglish');

        $this->get('/login')->assertOk()
            ->assertSee('<html lang="hi-Latn">', false)
            ->assertSee('Login karein')
            ->assertSee('Mujhe logged-in rakho');

        $this->actingAs(User::factory()->create());
        config(['market.force_provider' => 'fake']);
        $this->get('/')->assertOk()->assertSee('Sirf jaankari ke liye.')->assertSee('Sab refresh karo');
        $this->get('/blocks/gift_nifty')->assertOk()->assertSee('GIFT Nifty aur Market Status')->assertSee('Last update');
        $this->get('/blocks/option_chain_nifty')->assertOk()->assertSee('Kul call OI')->assertSee('Pichle snapshot se');
        $this->get('/journal')->assertOk()->assertSee('Nayi entry')->assertSee('Entry save karo');
        $this->get('/backtest')->assertOk()->assertSee('Abhi history nahi');

        $this->get('/locale/en');
        $this->get('/')->assertOk()->assertSee('Information only.')->assertDontSee('Sirf jaankari');
    }

    public function test_cookie_alone_restores_language(): void
    {
        $this->withCookie('locale', 'hinglish')->get('/login')->assertSee('Login karein');
    }

    public function test_unknown_language_is_404(): void
    {
        $this->get('/locale/fr')->assertNotFound();
    }

    public static function locales(): array
    {
        return ['hinglish' => ['hinglish'], 'hindi' => ['hi']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('locales')]
    public function test_every_translatable_string_is_translated(string $locale): void
    {
        $json = json_decode(file_get_contents(lang_path($locale.'.json')), true);
        $this->assertIsArray($json);

        foreach (['movers', 'oi_buildup', 'events', 'deals', 'activity'] as $k) {
            $this->assertArrayHasKey(config("market.labels.{$k}"), $json);
        }
        $files = array_merge(
            glob(resource_path('views/**/*.blade.php')),
            glob(resource_path('views/*.blade.php')),
            glob(app_path('Http/Controllers/*.php')),
            glob(app_path('Support/Why.php')),
        );
        $missing = [];
        foreach ($files as $file) {
            preg_match_all("/__\\('((?:[^'\\\\]|\\\\.)+)'/", file_get_contents($file), $m);
            foreach ($m[1] as $key) {
                $key = stripslashes($key);
                if (! array_key_exists($key, $json)) {
                    $missing[] = basename($file).': '.$key;
                }
            }
        }

        $this->assertSame([], $missing, "Missing {$locale} translations:\n".implode("\n", $missing));
    }

    public function test_hindi_locale(): void
    {
        $this->get('/locale/hi')->assertRedirect()->assertCookie('locale', 'hi');
        $this->signIn();
        $this->get('/news')->assertOk()->assertSee('lang="hi"', false)->assertSee('हिंदी');
    }
}
