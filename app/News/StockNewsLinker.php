<?php

namespace App\News;

use App\Models\NewsItem;
use Illuminate\Support\Collection;

/**
 * Finds which stocks were named in recent headlines. Matching is by company
 * name or symbol (case-sensitive, whole words) from config market.watch.aliases.
 */
class StockNewsLinker
{
    /**
     * @param  array<string, float|null>  $changes  today's % change by symbol, when known
     * @return Collection<int, array{symbol: string, count: int, change_pct: ?float, items: Collection}>
     */
    public function recent(array $changes = [], ?int $hours = null, ?int $limit = null): Collection
    {
        $hours ??= (int) config('market.watch.news_hours', 24);
        $limit ??= (int) config('market.watch.news_stocks', 15);

        $aliases = (array) config('market.watch.aliases', []);
        foreach (array_keys($changes) as $sym) {
            $aliases[$sym] ??= [$sym];
        }
        $patterns = collect($aliases)->map(fn ($names) => '/(?<![\pL\pN])(?:'.collect($names)->map(fn ($n) => preg_quote($n, '/'))->implode('|').')(?![\pL\pN])/u');

        $news = NewsItem::where('published_at', '>=', now()->subHours($hours))->orderByDesc('published_at')->get();

        $hits = [];
        foreach ($news as $item) {
            foreach ($patterns as $sym => $re) {
                if (preg_match($re, $item->title)) {
                    $hits[$sym][] = $item;
                }
            }
        }

        return collect($hits)
            ->map(fn ($items, $sym) => ['symbol' => (string) $sym, 'count' => count($items), 'change_pct' => $changes[$sym] ?? null, 'items' => collect($items)->take(3)])
            ->sortByDesc('count')->take($limit)->values();
    }
}
