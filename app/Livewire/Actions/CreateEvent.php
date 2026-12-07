<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Concerns\NormalizesEventAttributes;
use App\Models\Event;
use App\Models\Persona;
use App\Models\User;
use App\Support\ActingPersona;
use App\Support\Throttle;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Announce an event (a gig, a show, a release party).
 *
 * The action is the single mutation point for the profile's
 * "Add event" modal: the component validates the input and the
 * action writes the row, so the two can never disagree about
 * what is valid.
 *
 * The event always belongs to the ACTIVE PERSONA -- an artist
 * can only announce their own dates, so there is no `persona_id` in
 * the payload at all (there is nothing to tamper with).
 */
class CreateEvent
{
    use NormalizesEventAttributes;

    /**
     * @param  array{title: string, venue?: string|null, city?: string|null, country?: string|null, starts_at: string, ends_at?: string|null, description?: string|null, ticket_url?: string|null, links?: array<int, mixed>|null, is_public?: bool}  $data
     */
    public function create(array $data, ?Persona $for = null): Event
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            throw ValidationException::withMessages([
                'title' => [__('You have to be signed in to announce an event.')],
            ]);
        }

        // Rate limit: 30 events a day per user. An artist
        // announces a date now and then, not every minute.
        Throttle::hit('events:'.(int) $user->id, 30, 86400);

        // The event belongs to the persona the caller names (the
        // profile's "Add event" button passes the profile's own
        // persona), or to the ACTIVE persona when it names none.
        $persona = $for !== null && $for->isManagedBy($user)
            ? $for
            : ActingPersona::require('title', __('You need a persona to announce an event.'));

        $startsAt = $this->parseEventDate($data['starts_at']);
        $endsAt = $this->normaliseEventEnd($data['ends_at'] ?? null, $startsAt);

        return Event::create([
            'persona_id' => $persona->id,
            'title' => $this->normaliseEventTitle($data['title']),
            'venue' => $this->cleanEventField($data['venue'] ?? null),
            'city' => $this->cleanEventField($data['city'] ?? null),
            'country' => $this->cleanEventField($data['country'] ?? null),
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'description' => $this->cleanEventField($data['description'] ?? null),
            'ticket_url' => $this->cleanEventField($data['ticket_url'] ?? null),
            'links' => $this->normaliseEventLinks(is_array($data['links'] ?? null) ? $data['links'] : null),
            'is_public' => (bool) ($data['is_public'] ?? true),
        ]);
    }
}
