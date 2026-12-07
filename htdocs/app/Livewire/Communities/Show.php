<?php

declare(strict_types=1);

namespace App\Livewire\Communities;

use App\Concerns\InteractsWithTrackLikesAndReposts;
use App\Concerns\InteractsWithTrackPromotion;
use App\Livewire\Communities\Actions\ToggleSubscription;
use App\Livewire\Communities\Actions\UpdateCommunityProfile;
use App\Livewire\Communities\Actions\Vote;
use App\Models\Community;
use App\Models\CommunityMember;
use App\Models\CommunityPost;
use App\Models\Track;
use App\Rules\SupportedImageMime;
use App\Support\Seo;
use App\Support\SeoContext;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/**
 * The community feed page. Mounted at
 * `/c/{community:slug}`. Renders the list of
 * posts inside the community (default sort:
 * hot = pinned first, then score, then date),
 * a community header (name, description,
 * subscriber count, join button), and a
 * sidebar (description, mods list).
 *
 * The sort selector in the URL is `?sort=`
 * with values `hot` (default), `new`,
 * `top`, `controversial`. The `new` sort is
 * also served by the dedicated `Communities\
 * All` route (which lives at
 * `/c/{community:slug}/all`); passing
 * `?sort=new` on the main route is
 * equivalent.
 *
 * Mod tools (pin, lock, remove, ban) live on
 * the post cards themselves -- the mod
 * dropdown is rendered conditionally based
 * on `Community::userIsMod()`. The full mod
 * log + banned user list land in Phase 6.
 *
 * @property-read LengthAwarePaginator<int, CommunityPost> $posts
 * @property-read Collection<int, Track> $topTracks
 * @property-read CommunityMember|null $viewerMembership
 * @property-read bool $viewerIsBanned
 * @property-read bool $viewerIsMod
 */
#[Layout('layouts.landing')]
class Show extends Component
{
    use InteractsWithTrackLikesAndReposts, InteractsWithTrackPromotion;
    use WithFileUploads;
    use WithPagination;

    /**
     * The community slug, captured by the
     * route's `{community:slug}` binding.
     * The route-model binding resolves the
     * Community model on mount, so this
     * property holds the model (not the
     * raw string).
     */
    #[Locked]
    public Community $community;

    /**
     * The current sort order. Bound to the
     * `?sort=` query string via `#[Url]`
     * so the URL is shareable. Defaults to
     * `hot` (pinned first, then by score).
     * Only meaningful when `$view = 'posts'`
     * (the default).
     */
    #[Url(as: 'sort', except: 'hot')]
    public string $sort = 'hot';

    /**
     * Which feed surface to render. Values:
     *   - 'posts'  (default) -- the post
     *                feed, sorted by
     *                `$sort`. The
     *                historical behavior.
     *   - 'tracks'          -- the top
     *                liked tracks that
     *                have been shared
     *                (pinned) in this
     *                community. The
     *                `$sort` parameter
     *                is ignored in this
     *                view; the sort is
     *                always "most likes
     *                first".
     *
     * The view is bound to the `?view=`
     * query string so the URL is shareable
     * (e.g. `/c/{slug}?view=tracks` is
     * a stable link to the tracks tab).
     */
    #[Url(as: 'view', except: 'posts')]
    public string $view = 'posts';

    /**
     * Disable the URL `?page=N` query string
     * for the page number. Sort and view are
     * preserved in the URL (so `?sort=new`
     * and `?view=tracks` are shareable), but
     * the page number is transient -- reloading
     * the page resets to page 1. This matches
     * the existing Stream index behaviour.
     *
     * @var array<string, array<string, mixed>>
     */
    protected $queryString = [
        'sort' => ['except' => 'hot'],
        'view' => ['except' => 'posts'],
    ];

    /**
     * The currently-paginated posts. Wrapped
     * in a Computed property so the query
     * is cached per request -- the view
     * calls `$this->posts` and Livewire
     * only re-runs the query when one of
     * the inputs (community, sort) changes.
     *
     * @return LengthAwarePaginator<int, CommunityPost>
     */
    #[Computed]
    public function posts(): LengthAwarePaginator
    {
        $query = $this->community->posts()->visible();

        return match ($this->sort) {
            'new' => $query
                ->orderByDesc('is_pinned')
                ->orderByDesc('created_at')
                ->paginate(20),
            'top' => $query
                ->orderByDesc('is_pinned')
                ->orderByDesc('score')
                ->orderByDesc('created_at')
                ->paginate(20),
            'controversial' => $query
                ->orderByDesc('is_pinned')
                // "Controversial" sort uses
                // Reddit's formula:
                //   (up + down) * min(up, down) / max(up, down)
                // The factor goes up when there
                // are many votes AND the up/down
                // split is close to 50/50. We
                // can't express this in pure
                // SQL without a function; the
                // closest portable approximation
                // is `MIN(up, down)` -- which
                // captures "many close votes"
                // for the top of the sort.
                ->orderByRaw('MIN(upvotes_count, downvotes_count) DESC')
                ->orderByDesc('created_at')
                ->paginate(20),
            default => $query
                ->orderByDesc('is_pinned')
                // Hot sort: (score - 1) /
                // pow((age_hours + 2), 1.5) --
                // Reddit's algorithm,
                // simplified. Implemented as a
                // raw expression so SQLite and
                // MySQL both handle it.
                ->orderByRaw('(score - 1) / POW(((julianday("now") - julianday(created_at)) * 24) + 2, 1.5) DESC')
                ->orderByDesc('created_at')
                ->paginate(20),
        };
    }

    /**
     * The current user's membership row for
     * this community, if any. Used by the
     * header to render the right
     * "Join" / "Joined" / "Owner" badge.
     */
    #[Computed]
    public function viewerMembership(): ?CommunityMember
    {
        $userId = Auth::id();
        if ($userId === null) {
            return null;
        }

        return $this->community->memberships()
            ->where('user_id', $userId)
            ->first();
    }

    /**
     * The top-rated tracks that have been
     * shared in this community, ranked by
     * `likes_count DESC`. A track qualifies
     * if it has at least one post in this
     * community with `pinned_track_id =
     * tracks.id` (the same relation that
     * drives the inline `community-track-card`
     * on a post page).
     *
     * The cap is 20 (no pagination -- the
     * "Top Tracks" tab is meant to be a quick
     * glance at what's hot, not an exhaustive
     * leaderboard). If we ever want a
     * paginated leaderboard, the right next
     * step is a dedicated route
     * (e.g. `/c/{slug}/tracks`) rather than
     * turning the tab into a paginator.
     *
     * Why `is_public = true` is enforced: a
     * private track is only streamable by its
     * owner, so listing it in a public
     * "top tracks" feed would leak the
     * existence of a private URL. The
     * counter caches are still maintained on
     * private tracks (so the owner can see
     * their own stats), but they don't
     * surface here.
     *
     * The query uses a sub-select
     * (`whereIn`) to find the track ids
     * referenced by posts in this community.
     * We don't `distinct` the track ids --
     * the same track can be pinned to
     * multiple posts (the model allows it),
     * and `whereIn` deduplicates implicitly
     * (SQLite's `IN` is a set membership
     * test, not a row-level filter).
     *
     * @return EloquentCollection<int, Track>
     */
    #[Computed]
    public function topTracks(): EloquentCollection
    {
        $pinnedTrackIds = $this->community->posts()
            ->visible()
            ->whereNotNull('pinned_track_id')
            ->pluck('pinned_track_id')
            ->unique()
            ->values();

        if ($pinnedTrackIds->isEmpty()) {
            return Track::query()->whereRaw('0 = 1')->get();
        }

        return Track::query()
            ->whereIn('id', $pinnedTrackIds)
            ->where('is_public', true)
            ->with('persona:id,name,slug')
            ->orderByDesc('likes_count')
            ->orderByDesc('created_at')
            ->limit(20)
            ->get();
    }

    /**
     * Whether the current viewer is banned
     * from this community. Banned users see
     * a banner at the top of the page and
     * cannot interact (post / vote / comment).
     */
    #[Computed]
    public function viewerIsBanned(): bool
    {
        return $this->community->userIsBanned(Auth::user());
    }

    /**
     * Whether the current viewer is a
     * moderator (Admin / Moderator / Owner).
     * Drives the mod tools dropdown on the
     * sidebar and the mod actions on each
     * post card.
     */
    #[Computed]
    public function viewerIsMod(): bool
    {
        // The rule lives in the policy (`CommunityPolicy::moderate`).
        return Gate::forUser(Auth::user())->allows('moderate', $this->community);
    }

    /**
     * Toggle the viewer's subscription to
     * this community. Forwards to the
     * `ToggleSubscription` action.
     */
    public function toggleSubscription(): void
    {
        if (Auth::id() === null) {
            $this->redirectRoute('login');

            return;
        }

        (new ToggleSubscription)->toggle($this->community);
    }

    /**
     * Upvote / downvote a post from the
     * community feed. Same shape as
     * `Posts\Show::vote()` so the partial
     * `community-post.blade.php` can call
     * it from either page without
     * conditional `wire:click` targets.
     *
     * Delegates to the shared `Vote` action
     * which handles ban checks,
     * counter-cache updates, and the
     * rate-limited upvote notification.
     */
    public function vote(int $postId, int $value): void
    {
        if (Auth::id() === null) {
            $this->redirectRoute('login');

            return;
        }

        $post = CommunityPost::find($postId);

        if ($post === null || $post->community_id !== $this->community->id) {
            return;
        }

        (new Vote)->onPost($post, $value);
    }

    // -----------------------------------------------------------------
    // Edit community modal (admin / owner only)
    // -----------------------------------------------------------------
    //
    // The owner (and admins) of the community can
    // open a Flux modal that edits the community's
    // avatar + banner (the two croppable images).
    // The same cropper UX is used so the upload /
    // preview pattern is identical to the profile
    // page.
    //
    // The community name and description are NOT
    // editable here -- they're handled by their own
    // flows. Editing the name would re-slug the URL,
    // which has wider implications (broken
    // bookmarks, search engine indexes, mod log
    // entries) and deserves its own UI. The edit
    // button only opens the appearance editor, not
    // a full community-rename flow.
    //
    // The image-cropper Alpine component
    // dispatches `cropper:*:preview-ready` /
    // `cropper:*:preview-cleared` events on
    // commit / cancel, and the modal's
    // `showEditCommunityModal = false`
    // transition (set by closeEditCommunityModal
    // or by saveCommunityEdit) clears the local
    // preview URL via a $wire.$watch so the
    // header reverts to the saved image on disk.

    public bool $showEditCommunityModal = false;

    public mixed $editAvatar = null;

    public mixed $editBanner = null;

    public bool $removeBanner = false;

    /**
     * Open the edit community modal. Owner /
     * admin / moderator only -- a regular
     * member hitting this method (e.g. via a
     * hand-crafted Livewire call) is a no-op.
     */
    public function openEditCommunityModal(): void
    {
        if (! Gate::forUser(Auth::user())->allows('moderate', $this->community)) {
            return;
        }

        $this->editAvatar = null;
        $this->editBanner = null;
        $this->removeBanner = false;
        $this->resetErrorBag();
        $this->showEditCommunityModal = true;
    }

    /**
     * Close the modal and clear the form state.
     * Called on cancel and after a successful
     * save.
     */
    public function closeEditCommunityModal(): void
    {
        $this->showEditCommunityModal = false;
        $this->editAvatar = null;
        $this->editBanner = null;
        $this->removeBanner = false;
        $this->resetErrorBag();
    }

    /**
     * Validation rules for the community edit form.
     * The avatar / banner slots are sized the same
     * as the user profile slots (1:1 and 6:1
     * respectively) so the same cropper config can
     * be reused with just the slot name swapped.
     *
     * @return array<string, array<int, mixed>>
     */
    public function communityEditRules(): array
    {
        $avatarMaxKb = (int) ceil(((int) config('media.community_avatar.max_bytes')) / 1024);
        $bannerMaxKb = (int) ceil(((int) config('media.community_banner.max_bytes')) / 1024);

        return [
            'editAvatar' => ['nullable', 'file', 'max:'.$avatarMaxKb, new SupportedImageMime],
            'editBanner' => ['nullable', 'file', 'max:'.$bannerMaxKb, new SupportedImageMime],
            'removeBanner' => ['boolean'],
        ];
    }

    /**
     * Persist the edit form. Validates, dispatches
     * to `UpdateCommunityProfile`, refreshes the
     * in-memory community (so the header re-renders
     * with the new avatar / banner), and closes
     * the modal. Owner / admin / moderator only
     * -- a defence-in-depth check at the entry
     * point keeps the response snappy for
     * hand-crafted Livewire calls.
     */
    public function saveCommunityEdit(): void
    {
        if (! Gate::forUser(Auth::user())->allows('moderate', $this->community)) {
            return;
        }

        $validated = $this->validate($this->communityEditRules());

        (new UpdateCommunityProfile)->update($this->community, [
            'avatar' => $validated['editAvatar'] ?? null,
            'banner' => $validated['editBanner'] ?? null,
            'removeBanner' => (bool) ($validated['removeBanner'] ?? false),
        ]);

        // Refresh so the page's header reflects
        // the new values without a full page
        // reload.
        $this->community->refresh();

        $this->closeEditCommunityModal();
    }

    public function render(): View
    {
        // The SEO metadata of the community. A PRIVATE community is
        // not for a search engine.
        app(SeoContext::class)->set(Seo::forCommunity($this->community));

        return view('livewire.communities.show', [
            'posts' => $this->posts,
            'topTracks' => $this->topTracks,
            'viewerMembership' => $this->viewerMembership,
            'viewerIsBanned' => $this->viewerIsBanned,
            'viewerIsMod' => $this->viewerIsMod,
            // `isAdmin` is the "can edit community
            // appearance" flag. We use `userIsMod`
            // (owner + admin + moderator) so that
            // moderators can also update the
            // community's avatar + banner. The
            // admin-only checks (promote / demote
            // mods, ban users) are elsewhere.
            'isAdmin' => Gate::forUser(Auth::user())->allows('moderate', $this->community),
        ]);
    }
}
