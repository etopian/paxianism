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
 * Returns the freshly-created Comment so the calling Livewire component
 * can prepend it to its in-memory list for an optimistic UI update.
 */
class PostComment
{
    public function post(Track $track, string $body): Comment
    {
        $userId = Auth::id();

        if ($userId === null) {
            throw ValidationException::withMessages([
                'body' => [__('You must be signed in to comment.')],
            ]);
        }

        $validated = validator(
            ['body' => $body],
            ['body' => ['required', 'string', 'min:1', 'max:2000']],
        )->validate();

        return Comment::create([
            'user_id' => $userId,
            'track_id' => $track->id,
            'body' => $validated['body'],
        ]);
    }
}
