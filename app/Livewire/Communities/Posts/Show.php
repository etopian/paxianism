<?php

declare(strict_types=1);

namespace App\Livewire\Communities\Posts;

use App\Livewire\Communities\Actions\ToggleSubscription;
use App\Models\Community;
use App\Models\CommunityPost;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Single community post page. Mounted at
 * `/c/{community:slug}/post/{post:id}`.
 * Shows the full post body, the comment
 * thread, the vote controls, and the mod
 * actions (for moderators).
 *
 * The route uses the post's `id` (not
 * `slug`) as the URL parameter; posts
 * don't have user-facing slugs in the
 * MVP.
 *
 * Comment thread and reply form land in
 * Phase 5. This Phase 4 implementation
 * renders the post body and the comment
 * thread placeholder; voting is wired up
 * but tested minimally because the
 * dedicated vote tests land in Phase 5.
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

        $this->community = $community;
        $this->post = $post;
    }

    public function render(): View
    {
        return view('livewire.communities.posts.show', [
            'post' => $this->post,
            'community' => $this->community,
        ]);
    }
}
