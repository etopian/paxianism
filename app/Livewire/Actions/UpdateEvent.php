<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Concerns\NormalizesEventAttributes;
use App\Models\Event;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Change an event that has already been announced.
 *
 * The action is the mutation point behind the "Edit" button on
 * an event row: the component validates the input and the
 * action writes the row.
 *
 * **Only a manager of the event's persona may change it.** The
 * check lives here as well as in the component -- a hand-crafted
 * Livewire call that names somebody else's event must not
 * rewrite it.
 */
class UpdateEvent
{
    use NormalizesEventAttributes;

    /**
     * @param  array{title: string, venue?: string|null, city?: string|null, country?: string|null, starts_at: string, ends_at?: string|null, description?: string|null, ticket_url?: string|null, links?: array<int, mixed>|null, is_public?: bool}  $data
     */
    public function update(Event $event, array $data): Event
    {
        $user = Auth::user();

        if ($user === null || ! $event->persona->isManagedBy($user)) {
            throw ValidationException::withMessages([
                'title' => [__('You can only change your own events.')],
            ]);
        }

        $startsAt = $this->parseEventDate($data['starts_at']);
        $endsAt = $this->normaliseEventEnd($data['ends_at'] ?? null, $startsAt);

        $event->fill([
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

        $event->save();

        return $event;
    }
}
