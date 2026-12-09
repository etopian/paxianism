<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\BuildsSearchPayload;
use App\Concerns\GeneratesUniqueServiceSlugs;
use App\Support\HtmlSanitizer;
use Database\Factories\ServiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Laravel\Scout\Searchable;

/**
 * A service a persona OFFERS -- "mixing
 * & mastering", "session guitar",
 * "cover art", ... The rich-text body is
 * written in the Tiptap editor and
 * sanitized on every save (see
 * `App\Support\HtmlSanitizer`); the read
 * view echoes the cached `body_html`.
 *
 * @property int $id
 * @property int $persona_id
 * @property string $slug
 * @property string $title
 * @property string|null $summary
 * @property string|null $location
 * @property string|null $body_html
 * @property string|null $body_text
 * @property bool $is_public
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Persona $persona
 */
#[Fillable([
    'persona_id',
    'slug',
    'title',
    'summary',
    'location',
    'body_html',
    'body_text',
    'is_public',
])]
class Service extends Model
{
    /** @use HasFactory<ServiceFactory> */
    use BuildsSearchPayload, GeneratesUniqueServiceSlugs, HasFactory, Searchable;

    /**
     * Bootstrap the model. Two concerns
     * live in the `saving` hook (so they
     * run on UPDATE as well as on CREATE):
     *
     *  1. Slug auto-generation from the
     *     title when the slug is empty.
     *  2. Sanitization: the `body_html`
     *     column holds SAFE html (the
     *     Tiptap editor is a UI, not a
     *     security boundary), and
     *     `body_text` is derived from it
     *     for the search index and the
     *     excerpts.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::saving(function (self $service): void {
            if (empty($service->slug)) {
                $service->slug = static::generateUniqueServiceSlug(
                    $service->title ?? '',
                );
            }

            $service->body_html = HtmlSanitizer::clean($service->body_html);
            $service->body_text = HtmlSanitizer::toText($service->body_html);

            // The location is free text ("Remote", "Berlin"); a
            // blank one is stored as NULL so the card and the read
            // view can hide it with a plain null check.
            $service->location = ($service->location !== null && trim($service->location) !== '')
                ? trim($service->location)
                : null;
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
        ];
    }

    /**
     * The persona that offers the service.
     *
     * @return BelongsTo<Persona, $this>
     */
    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class);
    }

    /**
     * Use the slug as the route key.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Scope to public services. Used by
     * the listing / directory / search
     * views so they don't have to
     * remember the `where('is_public',
     * true)` clause everywhere.
     *
     * @param  Builder<Service>  $query
     * @return Builder<Service>
     */
    public function scopePublic(Builder $query): Builder
    {
        return $query->where('is_public', true);
    }

    /**
     * The payload the search index holds
     * for a service. Only PUBLIC services
     * of UNBLOCKED personas are indexed
     * (see `shouldBeSearchable()`): a
     * private draft must not leak through
     * the search of a visitor who never
     * saw it.
     *
     * @return array<string, mixed>
     */
    public function toSearchableArray(): array
    {
        return [
            'id' => (string) $this->getKey(),
            'title' => (string) $this->title,
            'summary' => (string) ($this->summary ?? ''),
            'location' => (string) ($this->location ?? ''),
            'body_text' => (string) ($this->body_text ?? ''),
            'persona_name' => (string) ($this->persona->name ?? ''),
            'persona_slug' => (string) ($this->persona->slug ?? ''),
            'created_at' => $this->searchableTimestamp($this->created_at),
        ];
    }

    /**
     * Only a public service of an
     * unblocked persona belongs in the
     * index.
     */
    public function shouldBeSearchable(): bool
    {
        return $this->is_public && ! $this->persona->isBlocked();
    }

    /**
     * The rows the bulk import (`php
     * artisan scout:import`) walks: the
     * public ones, with the persona eager
     * loaded so the payload does not run
     * a query per row.
     *
     * @param  Builder<Service>  $query
     * @return Builder<Service>
     */
    protected function makeAllSearchableUsing(Builder $query): Builder
    {
        return $query
            ->with('persona:id,name,slug,blocked_at')
            ->public()
            ->whereHas('persona', fn (Builder $query) => $query->whereNull('blocked_at'));
    }

    /**
     * Plain-text excerpt for the listing
     * cards. Prefers the summary, falls
     * back to the body text. Truncated on
     * a word boundary.
     */
    public function excerpt(int $length = 160): string
    {
        $text = trim((string) ($this->summary !== null && $this->summary !== ''
            ? $this->summary
            : $this->body_text));

        if ($text === '' || mb_strlen($text) <= $length) {
            return $text;
        }

        $truncated = mb_substr($text, 0, $length);
        $lastSpace = mb_strrpos($truncated, ' ');

        if ($lastSpace !== false && $lastSpace > $length * 0.5) {
            $truncated = mb_substr($truncated, 0, $lastSpace);
        }

        return $truncated.'…';
    }
}
