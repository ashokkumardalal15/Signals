<?php

namespace Tests\Feature;

use App\Models\NewsItem;
use App\News\NewsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NewsTest extends TestCase
{
    use RefreshDatabase;

    private function rss(array $items): string
    {
        $x = '<?xml version="1.0"?><rss version="2.0"><channel><title>t</title>';
        foreach ($items as [$title, $link, $desc, $source]) {
            $x .= '<item><title>'.htmlspecialchars($title).'</title><link>'.$link.'</link><description>'.htmlspecialchars($desc).'</description>'
                .'<pubDate>Fri, 11 Dec 2026 06:30:00 GMT</pubDate>'.($source ? '<source url="https://x">'.$source.'</source>' : '').'</item>';
        }

        return $x.'</channel></rss>';
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['market.news.feeds' => [
            ['name' => 'Market Feed', 'region' => 'india', 'kind' => 'market', 'url' => 'https://market.test/rss'],
            ['name' => 'World Feed', 'region' => 'global', 'kind' => 'general', 'url' => 'https://world.test/rss'],
            ['name' => 'Broken Feed', 'region' => 'global', 'kind' => 'general', 'url' => 'https://broken.test/rss'],
        ]]);
        Http::fake([
            'market.test/*' => Http::response($this->rss([
                ['Company XYZ posts results - ET', 'https://a.test/1', 'Quarterly numbers out today for the company.', 'ET'],
                ['Same headline twice', 'https://a.test/2', '', null],
            ])),
            'world.test/*' => Http::response($this->rss([
                ['Fed holds interest rates steady', 'https://b.test/1', 'Central bank decision.', null],
                ['Football final ends in a draw', 'https://b.test/2', 'Sports news.', null],
                ['Same headline twice!', 'https://b.test/3', '', null],
            ])),
            'broken.test/*' => Http::response('nope', 503),
        ]);
    }

    public function test_fetch_keeps_market_feeds_and_only_market_items_from_general_feeds(): void
    {
        $r = app(NewsService::class)->fetch();

        $this->assertSame(3, $r['added']);
        $this->assertSame(['Broken Feed' => 'HTTP 503'], $r['failed']);
        $titles = NewsItem::pluck('title')->all();
        $this->assertContains('Company XYZ posts results', $titles);      // " - ET" suffix stripped
        $this->assertContains('Fed holds interest rates steady', $titles);
        $this->assertNotContains('Football final ends in a draw', $titles); // no market keyword
        $this->assertCount(1, array_filter($titles, fn ($t) => str_starts_with($t, 'Same headline'))); // deduped
        $this->assertSame(['fed', 'interest rates'], NewsItem::where('title', 'like', 'Fed%')->first()->keywords);

        $this->assertSame(0, app(NewsService::class)->fetch()['added']); // nothing new second time
    }

    public function test_keyword_matching_uses_whole_words(): void
    {
        $news = app(NewsService::class);
        $this->assertSame(['nifty'], $news->keywords('Nifty ends higher'));
        $this->assertSame([], $news->keywords('A federal holiday'));   // "fed" not inside "federal"
    }

    public function test_news_page_filters_and_languages(): void
    {
        $this->signIn();
        app(NewsService::class)->fetch();

        $this->get('/news')->assertOk()->assertSee('Market news')->assertSee('Company XYZ posts results')->assertSee('Fed holds interest rates steady')
            ->assertSee('Broken Feed (HTTP 503)');
        $this->get('/news?region=india')->assertOk()->assertSee('Company XYZ')->assertDontSee('Fed holds');
        $this->get('/news?region=global')->assertOk()->assertSee('Fed holds')->assertDontSee('Company XYZ');
        $this->get('/news?q=fed')->assertOk()->assertSee('Fed holds')->assertDontSee('Company XYZ');

        $this->get('/locale/hinglish');
        $this->get('/news')->assertOk()->assertSee('Market ki khabrein')->assertSee('Abhi laao');
    }

    public function test_fetch_now_button_and_guest_redirect(): void
    {
        $this->get('/news')->assertRedirect('/login');
        $this->signIn();
        $this->post('/news/refresh')->assertRedirect('/news')->assertSessionHas('status');
        $this->assertSame(3, NewsItem::count());
    }

    private function translateBody(string $hindi, string $roman): string
    {
        return json_encode([[[$hindi, 'src', null, null, 3], [null, null, $roman]], null, 'en']);
    }

    public function test_translates_headlines_to_hinglish_and_shows_them_by_language(): void
    {
        config(['market.news.translate.enabled' => true]);
        Http::fake(['translate.test/*' => Http::response($this->translateBody('हिंदी', "fed ne byaj daren sthir rakhin\nkendriya bank ka faisla"))]);

        $r = app(NewsService::class)->fetch();
        $this->assertSame(3, $r['translated']);
        $fed = NewsItem::where('title', 'like', 'Fed%')->first();
        $this->assertSame('Fed ne byaj daren sthir rakhin', $fed->title_hinglish);   // first letter capitalised
        $this->assertSame('Kendriya bank ka faisla', $fed->summary_hinglish);
        Http::assertSent(fn ($req) => str_contains($req->url(), 'translate.test') && str_contains($req->url(), 'tl=hi')
            && str_contains($req->url(), 'dt=rm') && str_contains(urldecode($req->url()), 'Fed holds interest rates steady'));

        $this->signIn();
        $this->get('/news')->assertOk()->assertSee('Fed holds interest rates steady')->assertDontSee('Fed ne byaj daren');   // English UI
        $this->get('/locale/hinglish');
        $this->get('/news')->assertOk()->assertSee('Fed ne byaj daren sthir rakhin')->assertSee('Kendriya bank ka faisla')
            ->assertSee('Asli (English)')->assertSee('Fed holds interest rates steady');
        $this->get('/news?q=byaj')->assertOk()->assertSee('Fed ne byaj daren');

        $this->assertSame('हिंदी', $fed->title_hindi);
        $this->get('/locale/hi');
        $this->get('/news')->assertOk()->assertSee('हिंदी')->assertDontSee('Fed ne byaj daren')->assertSee('Fed holds interest rates steady');
    }

    public function test_translation_block_pauses_and_keeps_english(): void
    {
        config(['market.news.translate.enabled' => true]);
        Http::fake(['translate.test/*' => Http::response('<html>Sorry...</html>', 429)]);

        $r = app(NewsService::class)->fetch();
        $this->assertSame(3, $r['added']);
        $this->assertSame(0, $r['translated']);
        $this->assertSame(0, NewsItem::whereNotNull('title_hinglish')->count());
        $this->assertSame(1, (int) NewsItem::max('translate_tries'));
        $this->assertTrue(\Illuminate\Support\Facades\Cache::has('news:translate_paused'));
        $this->assertSame(0, app(NewsService::class)->translatePending());          // paused: no more requests
        Http::assertSentCount(3 + 3);                                               // 3 feeds + one chunk only

        $this->signIn();
        $this->get('/locale/hinglish');
        $this->get('/news')->assertOk()->assertSee('Fed holds interest rates steady')->assertDontSee('Asli (English)');
    }

    public function test_romanized_parser_ignores_garbage(): void
    {
        $news = app(NewsService::class);
        $this->assertNull($news->romanized('<html>'));
        $this->assertNull($news->romanized('[[["only hindi","src"]]]'));
        $this->assertSame('nifty upar', $news->romanized($this->translateBody('x', ' nifty upar ')));
    }

    public function test_prune_removes_old_items(): void
    {
        NewsItem::create(['link_hash' => sha1('x'), 'title_hash' => sha1('x'), 'title' => 'old', 'link' => 'https://x', 'feed' => 'f', 'region' => 'india', 'published_at' => now()->subDays(40)]);
        $this->assertSame(1, app(NewsService::class)->prune());
    }
}
