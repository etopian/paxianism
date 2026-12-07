<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Models\Comment;
use App\Models\Track;
use App\Support\ActingPersona;
use App\Support\Throttle;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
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
 * `$parentId` is the comment ID this comment is a reply to, or null
 * for a top-level comment. Replies must belong to the SAME track as
 * the parent — a comment can't pull a reply out of one thread into
 * another, so the action layer re-checks `parent.track_id` even
 * though the caller (Tracks\Show) only ever passes parents loaded
 * from the same track's comment set. Defence in depth: a future
 * caller that passes a parent loaded from somewhere else can't
 * accidentally create a cross-track reply.
 *
 * Returns the freshly-created Comment so the calling Livewire component
 * can prepend it to its in-memory list for an optimistic UI update.
 */
class PostComment
{
    public function post(
        Track $track,
        string $body,
        ?int $timestampMs = null,
        ?int $parentId = null,
    ): Comment {
        $userId = Auth::id();

        if ($userId === null) {
            throw ValidationException::withMessages([
                'body' => [__('You must be signed in to comment.')],
            ]);
        }

        // The comment is posted AS the active persona.
        $persona = ActingPersona::require('body', __('You need a persona to comment.'));

        // The owner can close the comments on their track (the
        // "Allow people to comment on your track" switch in the
        // upload form). The check lives in the ACTION, not in the
        // view: hiding the composer is not an authorization
        // check -- a crafted request could still call the action.
        //
        // The rule lives in the policy (`TrackPolicy::comment`): the
        // track has to be visible to the visitor AND the comments
        // have to be open.
        if (! Gate::forUser(Auth::user())->allows('comment', $track)) {
            throw ValidationException::withMessages([
                'body' => [__('Comments are closed on this track.')],
            ]);
        }

        // Rate limit: 10 comments a minute per user. Livewire
        // actions have no per-route throttle middleware, so the
        // check has to live in the action.
        Throttle::hit('track-comments:'.$userId, 10, 60);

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

        // Resolve and validate the parent (if any). The DB-level
        // constraint only checks that the parent exists; the same-
        // track invariant is enforced here so a future caller that
        // passes a parent loaded from a different track can't
        // create a cross-track reply. The lookup uses `find()` on
        // a fresh query (not the model's loaded relation) so the
        // validation is independent of the caller's relationship
        // cache.
        $parent = null;
        if ($parentId !== null) {
            $parent = Comment::find($parentId);
            if ($parent === null || $parent->track_id !== $track->id) {
                throw ValidationException::withMessages([
                    'body' => [__('Invalid parent comment.')],
                ]);
            }
        }

        return Comment::create([
            'persona_id' => $persona->id,
            'track_id' => $track->id,
            'body' => $validated['body'],
            'timestamp_ms' => $capturedMs,
            'parent_id' => $parent?->id,
        ]);
    }
}
