<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A market-related headline from a public RSS feed (title, short summary, link). */
class NewsItem extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['link_hash', 'title_hash', 'title', 'title_hinglish', 'title_hindi', 'link', 'source', 'feed', 'region', 'summary', 'summary_hinglish', 'summary_hindi', 'keywords', 'translate_tries', 'published_at'];

    protected function casts(): array
    {
        return ['keywords' => 'array', 'published_at' => 'datetime'];
    }

    /** [title, summary] columns for the current UI language, or null for English. */
    protected function localColumns(): ?array
    {
        return match (app()->getLocale()) {
            'hinglish' => ['title_hinglish', 'summary_hinglish'],
            'hi' => ['title_hindi', 'summary_hindi'],
            default => null,
        };
    }

    /** True when the headline is shown translated (so the original can be offered too). */
    public function isTranslated(): bool
    {
        $c = $this->localColumns();

        return $c !== null && (bool) $this->{$c[0]};
    }

    /** Headline in the current UI language, falling back to the English original. */
    public function displayTitle(): string
    {
        return $this->isTranslated() ? $this->{$this->localColumns()[0]} : $this->title;
    }

    public function displaySummary(): ?string
    {
        return $this->isTranslated() ? ($this->{$this->localColumns()[1]} ?: $this->summary) : $this->summary;
    }
}
