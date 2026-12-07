<?php

declare(strict_types=1);

namespace App\Livewire\Communities\Actions;

use App\Enums\CommunityPostKind;
use App\Models\Community;
use App\Models\CommunityMember;
use App\Models\CommunityPost;
use App\Models\Track;
use App\Support\ActingPersona;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Submit a new community post that pins a
 * track. Used by the "Post to community"
 * popup in the track card's three-dot menu.
 *
 * The popup is mounted at
 * `PostTrackToCommunityModal` (a top-level
 * component that lives in the in-app and
 * landing layouts). The form has a small
 * set of fields: the community selector
 * (populated from the user's joined
 * communities), an optional title, an
 * optional body (a comment about the
 * track, used as the post body), and an
 * optional flair (only when the community
 * allows it).
 *
 * The post kind is `Text` -- the
 * `pinned_track_id` column carries the
 * music card preview. We don't reuse
 * the `Link` kind because a track is
 * not a URL; the music card is rendered
 * inline by `community-track-card.blade.php`
 * and links to the canonical track page.
 *
 * Validation:
 *  - `track` must be a real, public track.
 *    A private track is rejected because
 *    the post is by definition visible
 *    to everyone in the community (the
 *    post's visibility inherits from
 *    the community, not the track).
 *  - `community` must be one the user is
 *    subscribed to (so they can't post
 *    into a community they don't belong
 *    to).
 *  - `community` must not have banned
 *    the user.
 *  - `community` must have at least one
 *    post kind enabled (the user can
 *    always post a track-pinned post;
 *    a future feature flag could gate
 *    this, but for the MVP it's open).
 *  - `title` is optional, max 300 chars.
 *  - `body` is optional, max 50000 chars
 *    (a comment about the track).
 *  - `flair` is optional, max 64 chars,
 *    only if the community's
 *    `allow_post_flair` is on.
 *
 * Counter cache: the
 * `CommunityPost::boot()` `created`
 * listener increments
 * `users.tracks_count` (the post
 * author's count) and
 * `communities.posts_count` (out of
 * scope; the counter is read off the
 * community row when needed).
 */
class PostTrackToCommunity
{
    /**
     * @param  string|null  $title  Optional post title. Trimmed.
     * @param  string|null  $body  Optional post body (a comment about the track).
     * @param  string|null  $flair  Optional post flair. Trimmed.
     */
    public function execute(Track $track, Community $community, ?string $title = null, ?string $body = null, ?string $flair = null): CommunityPost
    {
        $userId = Auth::id();
        if ($userId === null) {
            throw ValidationException::withMessages(['community' => 'You must be signed in to post to a community.']);
        }

        if (! $track->is_public) {
            throw ValidationException::withMessages(['track' => 'Private tracks cannot be shared in communities.']);
        }

        // The user must be a member of the
        // community. The dropdown in the
        // modal only lists joined communities,
        // so this is a belt-and-braces check
        // against a forged request payload.
        $isMember = CommunityMember::query()
            ->where('community_id', $community->id)
            ->where('user_id', $userId)
            ->exists();

        if (! $isMember) {
            throw ValidationException::withMessages(['community' => 'You are not a member of this community.']);
        }

        // The rule lives in the policy (`CommunityPolicy::post`): a
        // banned member may not post.
        if (! Gate::forUser(Auth::user())->allows('post', $community)) {
            throw ValidationException::withMessages(['community' => 'You are banned from this community.']);
        }

        $title = $title !== null ? trim($title) : '';
        $body = $body !== null ? trim($body) : '';
        $flair = $flair !== null ? trim($flair) : '';

        if ($title !== '' && mb_strlen($title) > 300) {
            throw ValidationException::withMessages(['title' => 'Title is too long (max 300 characters).']);
        }
        if ($body !== '' && mb_strlen($body) > 50000) {
            throw ValidationException::withMessages(['body' => 'Post body is too long (max 50000 characters).']);
        }
        if ($flair !== '' && mb_strlen($flair) > 64) {
            throw ValidationException::withMessages(['flair' => 'Flair is too long (max 64 characters).']);
        }
        if ($flair !== '' && ! $community->allowPostFlair()) {
            throw ValidationException::withMessages(['flair' => 'This community does not allow post flair.']);
        }

        $persona = ActingPersona::require('community', 'You need a persona to post to a community.');

        $post = CommunityPost::create([
            'community_id' => $community->id,
            'persona_id' => $persona->id,
            'title' => $title !== '' ? $title : null,
            'body' => $body !== '' ? $body : null,
            'kind' => CommunityPostKind::Text,
            'pinned_track_id' => $track->id,
            'flair' => $flair !== '' ? $flair : null,
        ]);

        return $post;
    }
}
