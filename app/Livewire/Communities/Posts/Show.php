<?php

declare(strict_types=1);

namespace App\Livewire\Communities\Posts;

use App\Models\Community;
use App\Models\CommunityPost;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Single community post page. Mounted at
 * `/c/{community:slug}/post/{post:id}`.
 * Shows the full post body, the comment
 * thread, the vote controls, and the mod
 * actions (for moderators).
 *
 * The full implementation lands in
 * Phase 4 (post body rendering) and
 * Phase 5 (comments + voting). For
 * now this stub renders the post title,
 * body, and a "Comments" placeholder --
 * the build-out fills in the comment
 * thread and the reply form.
 *
 * The route uses the post's `id` (not
 * `slug`) as the URL parameter; posts
 * don't have user-facing slugs in the
 * MVP.
 */
#[Layout('layouts.landing')]
class Show extends Component
{
    public Community $community;
    public CommunityPost $post;

    /**
     * URL smuggling guard: the route binds
     * `{community:slug}` and `{post:id}`
     * independently. If the post doesn't
     * belong to the community (e.g. someone
     * navigates to `/c/music/post/42` when
     * post 42 lives in `/c/gaming`), this
     * 404s rather than rendering a cross-
     * community post. Mirrors the
     * `Articles\Show::mount()` pattern.
     */
    public function mount(Community $community, CommunityPost $post): void
    {
        if ($post->community_id !== $community->id) {
            abort(404);
        }

        // The mount-time check is duplicated
        // in the show() method so soft-deleted
        // posts (mod-removed) 404 for non-mods
        // -- the mod can still see them, but
        // the URL stays valid.
        $this->community = $community;
        $this->post = $post->isRemoved() && ! $community->userIsMod(auth()->user())
            ? abort(404)
            : $post;
    }

    public function render(): View
    {
        return view('livewire.communities.posts.show', [
            'post' => $this->post,
            'community' => $this->community,
        ]);
    }
}
