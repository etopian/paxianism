<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Models\Comment;
use App\Models\Track;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Post a comment on a track. Counter-cache (`Track.comments_count`) is
 * updated automatically by the Comment model's `created` event.
 *
 * `$timestampMs` is the playback position (milliseconds) when the user
 * hit "Post", captured from the global player / inline track-page
 * player via the Alpine `playerPosition` store. It's optional because:
 *  - guests posting from a profile / library page have no `position`
 *    to record;
 *  - users posting without ever hitting Play have no timestamp;
 *  - older callers (`tests/Feature/Music/CommentTest`) call this
 *    action without a timestamp for non-position assertions.
 *
 * Returns the freshly-created Comment so the calling Livewire component
 * can prepend it to its in-memory list for an optimistic UI update.
 */
class PostComment
{
    public function post(Track $track, string $body, ?int $timestampMs = null): Comment
    {
        $userId = Auth::id();

        if ($userId === null) {
            throw ValidationException::withMessages([
                'body' => [__('You must be signed in to comment.')],
            ]);
        }

        // Clamp the captured timestamp to a non-negative value. A
        // negative timestamp can land here in theory (rounding error
        // when the player boots and position briefly reads < 0) but
        // would be nonsensical to store. We treat <= 0 as "no
        // timestamp" so the column stays NULL rather than recording a
        // meaningless zero.
        $capturedMs = ($timestampMs !== null && $timestampMs > 0) ? $timestampMs : null;

        $validated = validator(
            ['body' => $body],
            ['body' => ['required', 'string', 'min:1', 'max:2000']],
        )->validate();

        return Comment::create([
            'user_id' => $userId,
            'track_id' => $track->id,
            'body' => $validated['body'],
            'timestamp_ms' => $capturedMs,
        ]);
    }
}
