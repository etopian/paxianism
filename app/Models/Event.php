<?php

declare(strict_types=1);

namespace App\Models;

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
    'is_public',
])]
class Event extends Model
{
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
        ];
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
}
