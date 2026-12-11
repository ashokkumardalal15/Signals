<?php

namespace App\News;

use App\Models\NewsItem;
use Carbon\Carbon;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use SimpleXMLElement;
use Throwable;

/**
 * Pulls public RSS feeds and keeps share-market news. Market feeds are kept
 * whole; general world/business feeds only when an item mentions a market
 * keyword. Failing feeds are logged and skipped, never fatal.
 */
class NewsService
{
    /** @return array{added: int, seen: int, failed: array<string, string>, translated: int} */
    public function fetch(): array
    {
        $feeds = (array) config('market.news.feeds', []);
        $http = config('market.http');

        try {
            $responses = Http::pool(fn (Pool $pool) => collect($feeds)->map(fn ($f, $i) => $pool->as((string) $i)
                ->withUserAgent($http['user_agent'])
                ->accept('application/rss+xml, application/xml, text/xml, */*')
                ->connectTimeout($http['connect_timeout'])
                ->timeout($http['timeout'])
                ->get($f['url']))->all());
        } catch (Throwable $e) {
            Log::warning('news: fetch failed', ['error' => $e->getMessage()]);

            return ['added' => 0, 'seen' => 0, 'failed' => ['all' => $e->getMessage()]];
        }

        $added = $seen = 0;
        $failed = [];
        foreach ($feeds as $i => $feed) {
            $res = $responses[(string) $i] ?? null;
            if (! $res instanceof Response || ! $res->successful()) {
                $failed[$feed['name']] = $res instanceof Response ? 'HTTP '.$res->status() : 'unreachable';

                continue;
            }
            try {
                foreach ($this->parse($res->body()) as $item) {
                    $seen++;
                    $added += $this->store($feed, $item) ? 1 : 0;
                }
            } catch (Throwable $e) {
                $failed[$feed['name']] = 'parse error';
                Log::warning('news: parse failed', ['feed' => $feed['name'], 'error' => $e->getMessage()]);
            }
        }

        Cache::forever('news:last_fetch', ['at' => now()->toIso8601String(), 'added' => $added, 'failed' => $failed]);

        $translated = $this->translatePending();

        return compact('added', 'seen', 'failed', 'translated');
    }

    /**
     * Add Hinglish (Roman-script) and Hindi (Devanagari) title/summary to the newest untranslated
     * items. Never throws; on a block/rate-limit it pauses for a cooldown.
     */
    public function translatePending(?int $limit = null): int
    {
        $cfg = (array) config('market.news.translate', []);
        if (! ($cfg['enabled'] ?? false) || Cache::has('news:translate_paused')) {
            return 0;
        }

        $items = NewsItem::where(fn ($w) => $w->whereNull('title_hinglish')->orWhereNull('title_hindi'))
            ->where('translate_tries', '<', (int) ($cfg['max_tries'] ?? 3))
            ->orderByDesc('published_at')
            ->limit($limit ?? (int) ($cfg['per_run'] ?? 60))
            ->get();

        $done = 0;
        foreach ($items->chunk(max(1, (int) ($cfg['concurrency'] ?? 6))) as $chunk) {
            try {
                $responses = Http::pool(fn (Pool $pool) => $chunk->map(fn (NewsItem $n) => $pool->as((string) $n->id)
                    ->withUserAgent(config('market.http.user_agent'))
                    ->connectTimeout(config('market.http.connect_timeout'))
                    ->timeout(config('market.http.timeout'))
                    // dt is repeated (t = translation, rm = romanization), so build the query by hand.
                    ->get($cfg['url'].'?'.http_build_query([
                        'client' => 'dict-chrome-ex', 'sl' => 'en', 'tl' => 'hi',
                        'q' => $n->title.($n->summary ? "\n".$n->summary : ''),
                    ], '', '&', PHP_QUERY_RFC3986).'&dt=t&dt=rm'))->values()->all());
            } catch (Throwable $e) {
                Log::warning('news: translate failed', ['error' => $e->getMessage()]);

                return $done;
            }

            $blocked = false;
            foreach ($chunk as $n) {
                $res = $responses[(string) $n->id] ?? null;
                $body = $res instanceof Response && $res->successful() ? $res->body() : '';
                $roman = $this->romanized($body);
                $hindi = $this->hindi($body);
                if ($roman === null || $hindi === null) {
                    $n->increment('translate_tries');
                    $blocked = $blocked || ($res instanceof Response && in_array($res->status(), [403, 429, 503], true));

                    continue;
                }
                [$title, $summary] = array_pad(explode("\n", $roman, 2), 2, null);
                [$hTitle, $hSummary] = array_pad(explode("\n", $hindi, 2), 2, null);
                $n->forceFill([
                    'title_hinglish' => Str::limit($this->tidy($title), 690),
                    'summary_hinglish' => $n->summary && $summary ? Str::limit($this->tidy($summary), 590) : null,
                    'title_hindi' => Str::limit($this->tidy($hTitle), 690),
                    'summary_hindi' => $n->summary && $hSummary ? Str::limit($this->tidy($hSummary), 590) : null,
                ])->save();
                $done++;
            }

            if ($blocked) {
                Cache::put('news:translate_paused', true, now()->addMinutes((int) ($cfg['cooldown_minutes'] ?? 30)));
                Log::notice('news: translation rate-limited, pausing');

                break;
            }
        }

        return $done;
    }

    /** The romanized (Latin-script) Hindi from a translate_a/single response. */
    public function romanized(string $body): ?string
    {
        $json = json_decode($body, true);
        if (! is_array($json) || ! is_array($json[0] ?? null)) {
            return null;
        }
        foreach ($json[0] as $seg) {
            if (is_array($seg) && array_key_exists(0, $seg) && $seg[0] === null && is_string($seg[2] ?? null) && trim($seg[2]) !== '') {
                return trim($seg[2]);
            }
        }

        return null;
    }

    /** The Devanagari Hindi translation (all translated segments joined). */
    public function hindi(string $body): ?string
    {
        $json = json_decode($body, true);
        if (! is_array($json) || ! is_array($json[0] ?? null)) {
            return null;
        }
        $text = collect($json[0])->filter(fn ($seg) => is_array($seg) && is_string($seg[0] ?? null))->map(fn ($seg) => $seg[0])->implode('');

        return trim($text) !== '' ? trim($text) : null;
    }

    protected function tidy(string $text): string
    {
        $text = trim(preg_replace('/[ \t]+/u', ' ', $text));

        return mb_strtoupper(mb_substr($text, 0, 1)).mb_substr($text, 1);
    }

    /** Delete items older than news.keep_days. */
    public function prune(): int
    {
        return NewsItem::where('published_at', '<', now()->subDays((int) config('market.news.keep_days', 30)))->delete();
    }

    /** Market keywords found in a text (whole words, case-insensitive). */
    public function keywords(string $text): array
    {
        $found = [];
        foreach ((array) config('market.news.keywords', []) as $kw) {
            if (preg_match('/(?<![\pL\pN])'.preg_quote($kw, '/').'(?![\pL\pN])/iu', $text)) {
                $found[] = $kw;
            }
        }

        return $found;
    }

    /** @return array<int, array{title: string, link: string, summary: ?string, source: ?string, published_at: ?Carbon}> */
    public function parse(string $xml): array
    {
        $prev = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NOCDATA | LIBXML_NONET);
        libxml_use_internal_errors($prev);
        if ($doc === false) {
            throw new \RuntimeException('Invalid XML');
        }

        $nodes = isset($doc->channel->item) ? $doc->channel->item : ($doc->entry ?? []);
        $out = [];
        foreach ($nodes as $n) {
            $link = trim((string) ($n->link['href'] ?? '') ?: (string) $n->link);
            $title = $this->clean((string) $n->title);
            if ($title === '' || ! Str::startsWith($link, ['http://', 'https://'])) {
                continue;
            }
            $source = trim((string) ($n->source ?? '')) ?: null;
            // Google News appends " - Publisher" to titles.
            if ($source && Str::endsWith($title, ' - '.$source)) {
                $title = Str::beforeLast($title, ' - '.$source);
            }
            $summary = $this->clean((string) ($n->description ?? $n->summary ?? ''));
            if ($summary !== '' && (Str::startsWith($summary, Str::limit($title, 40, '')) || mb_strlen($summary) < 20)) {
                $summary = '';
            }
            $date = (string) ($n->pubDate ?? $n->published ?? $n->updated ?? '');
            try {
                $published = $date !== '' ? Carbon::parse($date)->setTimezone(config('app.timezone')) : null;
            } catch (Throwable) {
                $published = null;
            }

            $out[] = [
                'title' => Str::limit($title, 490),
                'link' => $link,
                'summary' => $summary !== '' ? Str::limit($summary, 280) : null,
                'source' => $source,
                'published_at' => $published,
            ];
        }

        return $out;
    }

    protected function store(array $feed, array $item): bool
    {
        $keywords = $this->keywords($item['title'].' '.($item['summary'] ?? ''));
        if ($feed['kind'] !== 'market' && $keywords === []) {
            return false; // general news without a market angle
        }

        $linkHash = sha1($item['link']);
        $titleHash = sha1(Str::lower(preg_replace('/\W+/u', '', $item['title'])));
        if (NewsItem::where('link_hash', $linkHash)->orWhere('title_hash', $titleHash)->exists()) {
            return false;
        }

        $published = $item['published_at'] ?? now();
        if ($published->gt(now()->addHour())) {
            $published = now();
        }

        NewsItem::create([
            'link_hash' => $linkHash,
            'title_hash' => $titleHash,
            'title' => $item['title'],
            'link' => $item['link'],
            'source' => $item['source'] ?? Str::before($feed['name'], ' ·'),
            'feed' => $feed['name'],
            'region' => $feed['region'],
            'summary' => $item['summary'],
            'keywords' => $keywords,
            'published_at' => $published,
        ]);

        return true;
    }

    protected function clean(string $text): string
    {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text));
    }
}
