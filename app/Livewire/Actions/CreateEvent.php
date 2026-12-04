<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Models\Event;
use App\Models\User;
use App\Support\Throttle;
use Illuminate\Support\Carbon;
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
 * The event always belongs to the SIGNED-IN user -- an artist
 * can only announce their own dates, so there is no `user_id` in
 * the payload at all (there is nothing to tamper with).
 */
class CreateEvent
{
    /**
     * @param  array{title: string, venue?: string|null, city?: string|null, country?: string|null, starts_at: string, ends_at?: string|null, description?: string|null, ticket_url?: string|null, is_public?: bool}  $data
     */
    public function create(array $data): Event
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

        $title = trim($data['title']);

        if (mb_strlen($title) > 255) {
            throw ValidationException::withMessages([
                'title' => [__('The event title may not be longer than 255 characters.')],
            ]);
        }

        $startsAt = $this->parseDate($data['starts_at']);
        $endsAt = ($data['ends_at'] ?? null) !== null && $data['ends_at'] !== ''
            ? $this->parseDate((string) $data['ends_at'])
            : null;

        if ($endsAt !== null && $endsAt->lessThan($startsAt)) {
            throw ValidationException::withMessages([
                'ends_at' => [__('The event cannot end before it starts.')],
            ]);
        }

        return Event::create([
            'user_id' => $user->id,
            'title' => $title,
            'venue' => $this->clean($data['venue'] ?? null),
            'city' => $this->clean($data['city'] ?? null),
            'country' => $this->clean($data['country'] ?? null),
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'description' => $this->clean($data['description'] ?? null),
            'ticket_url' => $this->clean($data['ticket_url'] ?? null),
            'is_public' => (bool) ($data['is_public'] ?? true),
        ]);
    }

    /**
     * Parse a `Y-m-d\TH:i` value (what a `datetime-local` input
     * posts) into a Carbon instance.
     */
    private function parseDate(string $value): Carbon
    {
        $parsed = Carbon::createFromFormat('Y-m-d\TH:i', $value);

        if ($parsed === null) {
            throw ValidationException::withMessages([
                'starts_at' => [__('The date and time are not valid.')],
            ]);
        }

        return $parsed;
    }

    /**
     * Trim a value and turn an empty string into NULL.
     */
    private function clean(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
