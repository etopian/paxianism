<?php

declare(strict_types=1);

namespace App\Livewire\Communities\Actions;

use App\Models\CommunityComment;
use App\Models\CommunityCommentVote;
use App\Models\CommunityPost;
use App\Models\CommunityPostVote;
use App\Models\Persona;
use App\Notifications\CommunityCommentVoted;
use App\Notifications\CommunityPostVoted;
use App\Support\ActingPersona;
use App\Support\Throttle;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Up / down votes on community posts and comments.
 *
 * A vote is cast by the ACTIVE PERSONA (the identity the public
 * sees), while the ban / permission checks stay on the ACCOUNT:
 * membership and moderation are account-level.
 */
class Vote
{
    public function onPost(CommunityPost $post, int $value): ?int
    {
        $userId = Auth::id();
        if ($userId === null) {
            return null;
        }

        // Rate limit: 60 votes a minute per user.
        Throttle::hit('community-votes:'.$userId, 60, 60);

        $community = $post->community;

        // The rule lives in the policy (`CommunityPostPolicy::vote`):
        // a banned member may not vote.
        if (! Gate::forUser(Auth::user())->allows('vote', $post)) {
            return null;
        }

        if (! $community->allowVoting()) {
            return null;
        }

        if (! in_array($value, [-1, 0, 1], true)) {
            return null;
        }

        $persona = ActingPersona::current();

        if ($persona === null) {
            return null;
        }

        // Voting on your own post is
        // allowed (no restriction in
        // the data model) but we skip
        // the notification -- the
        // author doesn't need to be
        // told they voted on their
        // own post.
        $existing = CommunityPostVote::query()
            ->where('post_id', $post->id)
            ->where('persona_id', $persona->id)
            ->first();

        if ($value === 0) {
            if ($existing !== null) {
                $existing->delete();
            }

            return 0;
        }

        if ($existing === null) {
            CommunityPostVote::create([
                'post_id' => $post->id,
                'persona_id' => $persona->id,
                'value' => $value,
            ]);

            if ($value === 1 && $post->persona_id !== $persona->id) {
                $this->notifyPostVote($post, $persona->id);
            }

            return $value;
        }

        if ($existing->value === $value) {
            // Toggling the same direction
            // twice removes the vote.
            $existing->delete();

            return 0;
        }

        $existing->update(['value' => $value]);

        if ($value === 1 && $post->persona_id !== $persona->id) {
            $this->notifyPostVote($post, $persona->id);
        }

        return $value;
    }

    public function onComment(CommunityComment $comment, int $value): ?int
    {
        $userId = Auth::id();
        if ($userId === null) {
            return null;
        }

        // Rate limit: 60 votes a minute per user.
        Throttle::hit('community-votes:'.$userId, 60, 60);

        $community = $comment->post->community;

        // The rule lives in the policy (`CommunityCommentPolicy::vote`).
        if (! Gate::forUser(Auth::user())->allows('vote', $comment)) {
            return null;
        }

        if (! $community->allowVoting()) {
            return null;
        }

        if (! in_array($value, [-1, 0, 1], true)) {
            return null;
        }

        $persona = ActingPersona::current();

        if ($persona === null) {
            return null;
        }

        $existing = CommunityCommentVote::query()
            ->where('comment_id', $comment->id)
            ->where('persona_id', $persona->id)
            ->first();

        if ($value === 0) {
            if ($existing !== null) {
                $existing->delete();
            }

            return 0;
        }

        if ($existing === null) {
            CommunityCommentVote::create([
                'comment_id' => $comment->id,
                'persona_id' => $persona->id,
                'value' => $value,
            ]);

            if ($value === 1 && $comment->persona_id !== $persona->id) {
                $this->notifyCommentVote($comment, $persona->id);
            }

            return $value;
        }

        if ($existing->value === $value) {
            $existing->delete();

            return 0;
        }

        $existing->update(['value' => $value]);

        if ($value === 1 && $comment->persona_id !== $persona->id) {
            $this->notifyCommentVote($comment, $persona->id);
        }

        return $value;
    }

    private function notifyPostVote(CommunityPost $post, int $voterPersonaId): void
    {
        $author = $post->persona;

        if ($author->managersWereNotifiedRecently(CommunityPostVoted::class, [
            'voter_persona_id' => $voterPersonaId,
            'post_id' => $post->id,
        ])) {
            return;
        }

        $author->notifyManagers(new CommunityPostVoted(
            voter: Persona::find($voterPersonaId),
            post: $post,
        ), Persona::find($voterPersonaId));
    }

    private function notifyCommentVote(CommunityComment $comment, int $voterPersonaId): void
    {
        $author = $comment->persona;

        if ($author->managersWereNotifiedRecently(CommunityCommentVoted::class, [
            'voter_persona_id' => $voterPersonaId,
            'comment_id' => $comment->id,
        ])) {
            return;
        }

        $author->notifyManagers(new CommunityCommentVoted(
            voter: Persona::find($voterPersonaId),
            comment: $comment,
        ), Persona::find($voterPersonaId));
    }
}
