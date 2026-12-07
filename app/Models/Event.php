<?php

declare(strict_types=1);

namespace App\Models;

use App\Notifications\EventAnnounced;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A gig, a show, a release party -- a date on an artist's
 * calendar.
 *
 * The event belongs to the artist (the `persona`), carries the
 * "when" (`starts_at`), the "where" (`venue`, `city`, `country`)
 * and an optional link to the tickets (`ticket_url`).
 *
 * @property int $id
 * @property int $persona_id
 * @property string $title
 * @property string|null $venue
 * @property string|null $city
 * @property string|null $country
 * @property Carbon $starts_at
 * @property Carbon|null $ends_at
 * @property string|null $description
 * @property string|null $ticket_url
 * @property array<int, mixed>|null $links
 * @property bool $is_public
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Persona $persona
 */
#[Fillable([
    'persona_id',
    'title',
    'venue',
    'city',
    'country',
    'starts_at',
    'ends_at',
    'description',
    'ticket_url',
    'links',
    'is_public',
])]
class Event extends Model
{
    /**
     * How many extra links an event may carry.
     */
    public const MAX_LINKS = 10;

    /** @use HasFactory<EventFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_public' => 'boolean',
            'links' => 'array',
        ];
    }

    /**
     * Tell the followers that the event was announced.
     *
     * The notification goes to the accounts behind the personas
     * that follow the announcer -- never to the artist's own
     * accounts, and never for a private event (a private event is
     * a reminder for its owner, not an announcement).
     */
    protected static function booted(): void
    {
        static::created(function (self $event): void {
            if (! $event->is_public) {
                return;
            }

            // The persona exists: the foreign key cascades the
            // events away with it.
            $persona = $event->persona;

            $persona->notifyFollowers(
                new EventAnnounced($persona, $event),
                $persona,
            );
        });
    }

    /**
     * The persona that announced the event.
     *
     * @return BelongsTo<Persona, $this>
     */
    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class);
    }

    /**
     * The events that have not happened yet.
     *
     * @param  Builder<Event>  $query
     * @return Builder<Event>
     */
    public function scopeUpcoming(Builder $query): Builder
    {
        return $query->where('starts_at', '>=', now());
    }

    /**
     * The events that are over.
     *
     * @param  Builder<Event>  $query
     * @return Builder<Event>
     */
    public function scopePast(Builder $query): Builder
    {
        return $query->where('starts_at', '<', now());
    }

    /**
     * Has the event already happened?
     */
    public function isPast(): bool
    {
        return $this->starts_at->isPast();
    }

    /**
     * The place, as one line: "Koko, Camden" / "London" / "the
     * studio".
     */
    public function locationLabel(): string
    {
        $parts = array_filter([
            $this->venue,
            $this->city,
            $this->country,
        ], fn (?string $part): bool => $part !== null && trim($part) !== '');

        return implode(', ', $parts);
    }

    /**
     * The date and the time, in the viewer's locale: "Fri, 12 Dec
     * 2026 at 20:00".
     */
    public function startsAtLabel(): string
    {
        return $this->starts_at->translatedFormat('D, j M Y \a\t H:i');
    }

    /**
     * The extra links of the event (the `links` column), the
     * empty rows dropped.
     *
     * @return list<array{label: string, url: string}>
     */
    public function extraLinkRows(): array
    {
        $rows = [];

        foreach ($this->links ?? [] as $link) {
            if (! is_array($link)) {
                continue;
            }

            $url = trim((string) ($link['url'] ?? ''));

            if ($url === '') {
                continue;
            }

            $label = trim((string) ($link['label'] ?? ''));

            $rows[] = [
                'label' => $label !== '' ? $label : __('Link'),
                'url' => $url,
            ];
        }

        return $rows;
    }

    /**
     * The links of the event: the tickets first, then the extra
     * ones the artist added.
     *
     * @return list<array{label: string, url: string}>
     */
    public function linkRows(): array
    {
        $rows = [];

        if ($this->ticket_url !== null && trim($this->ticket_url) !== '') {
            $rows[] = ['label' => __('Tickets'), 'url' => $this->ticket_url];
        }

        return [...$rows, ...$this->extraLinkRows()];
    }
}
