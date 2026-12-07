<?php

declare(strict_types=1);

namespace App\Livewire\Communities\Posts;

use App\Livewire\Communities\Actions\DeletePost;
use App\Livewire\Communities\Actions\PostComment;
use App\Livewire\Communities\Actions\Vote;
use App\Models\Community;
use App\Models\CommunityComment;
use App\Models\CommunityPost;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * Single community post page. Mounted at
 * `/c/{community:slug}/post/{post:id}`.
 *
 * Phase 5 brings the full Phase 4 stub
 * up to spec: vote controls, comment
 * thread, reply form, and mod actions
 * (delete). The comment composer is on
 * this same component (not a separate
 * page) so posting is a one-step flow.
 *
 * `vote(int $value)` is the wire:click
 * target for the upvote / downvote
 * buttons. It delegates to the `Vote`
 * action and refreshes the post + the
 * viewer's vote in-memory so the next
 * render reflects the new state.
 *
 * `postComment()` submits a new
 * top-level comment. `postReply(int
 * $parentId)` submits a reply to a
 * specific comment.
 *
 * The comment thread is rendered
 * recursively by the `community-
 * comment` Blade partial.
 *
 * @property-read Collection<int, CommunityComment> $comments
 */
#[Layout('layouts.landing')]
class Show extends Component
{
    #[Locked]
    public Community $community;

    #[Locked]
    public CommunityPost $post;

    #[Validate('required|string|max:2000')]
    public string $newCommentBody = '';

    /**
     * The id of the comment the user is
     * currently replying to, or null
     * for top-level. The reply form is
     * rendered inline below the parent
     * comment when this is set.
     */
    #[Locked]
    public ?int $replyToCommentId = null;

    public string $replyBody = '';

    public function mount(Community $community, CommunityPost $post): void
    {
        if ($post->community_id !== $community->id) {
            abort(404);
        }

        // Eager-load the pinned track (and its uploader)
        // so the inline music card in the view doesn't
        // fire an N+1 query on every render. The view
        // only renders the card when the post has a
        // pinned track, but the eager-load is cheap on
        // a single-row page and avoids the roundtrip.
        $post->loadMissing(['pinnedTrack.persona:id,name,slug', 'persona:id,name,slug']);

        $this->community = $community;
        $this->post = $post;
    }

    /**
     * Upvote / downvote the post. The
     * `Vote::onPost()` action handles
     * the score / counter cache and
     * the unique (post, user)
     * constraint. After the action
     * returns, refresh the in-memory
     * post so the view sees the new
     * score and the new viewer vote.
     */
    public function vote(int $value): void
    {
        if (Auth::id() === null) {
            $this->redirectRoute('login');

            return;
        }

        (new Vote)->onPost($this->post, $value);
        $this->post->refresh();
    }

    /**
     * Same pattern for comments. The
     * `value` is forwarded to
     * `Vote::onComment()`.
     */
    public function voteComment(int $commentId, int $value): void
    {
        if (Auth::id() === null) {
            $this->redirectRoute('login');

            return;
        }

        $comment = CommunityComment::find($commentId);
        if ($comment === null) {
            return;
        }

        (new Vote)->onComment($comment, $value);
    }

    /**
     * Submit a top-level comment. The
     * form is below the post; the
     * action validates the body,
     * creates the row, and fires
     * notifications.
     */
    public function postComment(): void
    {
        if (Auth::id() === null) {
            $this->redirectRoute('login');

            return;
        }

        try {
            (new PostComment)->execute($this->post, $this->newCommentBody);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->errors());

            return;
        }

        $this->reset('newCommentBody');
        $this->post->refresh();
    }

    /**
     * Set the comment the user is
     * replying to. Called from the
     * "Reply" button on each comment.
     */
    public function startReply(int $commentId): void
    {
        $this->replyToCommentId = $commentId;
        $this->replyBody = '';
    }

    public function cancelReply(): void
    {
        $this->replyToCommentId = null;
        $this->replyBody = '';
    }

    /**
     * Submit a reply to a specific
     * comment. The form is inline
     * below the parent comment.
     */
    public function postReply(int $parentId): void
    {
        if (Auth::id() === null) {
            $this->redirectRoute('login');

            return;
        }

        $parent = CommunityComment::find($parentId);
        if ($parent === null || $parent->post_id !== $this->post->id) {
            return;
        }

        try {
            (new PostComment)->execute($this->post, $this->replyBody, $parentId);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->errors());

            return;
        }

        $this->cancelReply();
        $this->post->refresh();
    }

    /**
     * Author / mod delete. Authors can
     * delete within the 15-minute
     * window; mods can delete anytime.
     * Returns silently if the
     * permission check fails.
     */
    public function deletePost(): void
    {
        if (Auth::id() === null) {
            return;
        }

        (new DeletePost)->delete($this->post);
        $this->redirectRoute('communities.show', ['community' => $this->community->slug]);
    }

    /**
     * The top-level comments on this
     * post, ordered by score DESC
     * (then created_at ASC for stable
     * sort). Replies are loaded via
     * the `community-comment` partial
     * which eager-loads the
     * `replies()` relation.
     *
     * @return Collection<int, CommunityComment>
     */
    #[Computed]
    public function comments(): Collection
    {
        return $this->post->comments()
            ->whereNull('parent_id')
            ->with(['persona:id,name,slug', 'replies.persona:id,name,slug', 'replies.replies.persona:id,name,slug'])
            ->orderByDesc('score')
            ->orderBy('created_at', 'asc')
            ->get();
    }

    public function render(): View
    {
        return view('livewire.communities.posts.show', [
            'post' => $this->post,
            'community' => $this->community,
            'comments' => $this->comments,
            'replyToCommentId' => $this->replyToCommentId,
        ]);
    }
}
