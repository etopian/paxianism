<?php

declare(strict_types=1);

namespace App\Livewire\Profiles;

use App\Livewire\Actions\PostComment as PostCommentAction;
use App\Livewire\Actions\ToggleFollow;
use App\Livewire\Actions\ToggleRepost as ToggleRepostAction;
use App\Livewire\Actions\ToggleTrackLike as ToggleTrackLikeAction;
use App\Models\Like;
use App\Models\Playlist;
use App\Models\Repost;
use App\Models\Track;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Public user profile. Both authed and guest visitors see the same
 * page; only the follow button is conditional.
 *
 * Privacy: private tracks are hidden from everyone except the owner.
 * On the owner's own profile, both public and private tracks are
 * shown. The follow action is a no-op for guests and the owner
 * viewing their own profile.
 *
 * The page has a SoundCloud-style tab bar driven by the optional
 * `tab` route segment:
 *
 *   - /u/{username}                "All"      mixed feed (today:
 *                                                own tracks; future
 *                                                work: own tracks +
 *                                                reposts merged by
 *                                                date).
 *   - /u/{username}/popular-tracks "Popular"  own tracks ordered by
 *                                                likes_count desc.
 *   - /u/{username}/tracks         "Tracks"   own tracks ordered by
 *                                                created_at desc
 *                                                (same shape as "All"
 *                                                for now, separate
 *                                                route so the data
 *                                                layer can diverge
 *                                                later without a
 *                                                migration).
 *   - /u/{username}/albums         "Albums"   placeholder (no album
 *                                                concept in this MVP).
 *   - /u/{username}/sets           "Playlists" owned playlists.
 *   - /u/{username}/reposts        "Reposts"  tracks the user has
 *                                                reposted.
 *
 * The route's `where('tab', ...)` constraint means a misspelled
 * segment 404s before reaching the component, so `$tab` is always
 * one of the known values (or null for the default "All" view).
 *
 * @property-read LengthAwarePaginator<int, Track>|LengthAwarePaginator<int, Track&object{pivot: Pivot}>|Collection<int, Playlist> $tabContent
 * @property-read string $activeTab
 * @property-read bool $isFollowing
 */
#[Layout('layouts.landing')]
#[Title('Profile')]
class Show extends Component
{
    public User $user;

    /**
     * Tab key from the URL. `null` means "All" (the default
     * landing tab when the segment is omitted). Validated
     * against a whitelist in `mount()` so a hand-crafted
     * value can't slip through if the route constraint is
     * ever loosened.
     */
    public ?string $tab = null;

    /**
     * Whitelist of valid tab slugs. The order is meaningful:
     * the tab bar renders left-to-right in this order, and
     * `activeTab()` uses it to pick the canonical label.
     */
    public const TABS = [
        'all' => ['slug' => null, 'label' => 'All', 'url' => null],
        'popular-tracks' => ['slug' => 'popular-tracks', 'label' => 'Popular tracks', 'url' => 'popular-tracks'],
        'tracks' => ['slug' => 'tracks', 'label' => 'Tracks', 'url' => 'tracks'],
        'albums' => ['slug' => 'albums', 'label' => 'Albums', 'url' => 'albums'],
        'sets' => ['slug' => 'sets', 'label' => 'Playlists', 'url' => 'sets'],
        'reposts' => ['slug' => 'reposts', 'label' => 'Reposts', 'url' => 'reposts'],
    ];

    private const PER_PAGE = 12;

    public function mount(User $user, ?string $tab = null): void
    {
        $this->user = $user;
        $this->tab = $this->normaliseTab($tab);
    }

    /**
     * Whitelist the inbound tab. A bad value (defence in depth
     * on top of the route regex) collapses to null so the
     * component never has to deal with an unknown key.
     */
    private function normaliseTab(?string $tab): ?string
    {
        if ($tab === null) {
            return null;
        }
        foreach (self::TABS as $def) {
            if ($def['slug'] === $tab) {
                return $tab;
            }
        }

        return null;
    }

    /**
     * The active tab key, in the same form as the URL segment
     * (or null for the default "All"). The Blade view uses
     * this to set the `aria-current="page"` attribute on the
     * corresponding tab and to choose which data slice to
     * render below the header.
     */
    #[Computed]
    public function activeTab(): ?string
    {
        return $this->tab;
    }

    /**
     * Per-tab content. Returns a paginator for track-shaped
     * tabs, a paginator of Repost models for the reposts
     * tab (the view reads `$repost->track->title` off each
     * item), or a non-paginated collection for the
     * playlists tab (set counts are small enough that
     * pagination is overkill, and SoundCloud's profile
     * page renders them in a single column without page
     * numbers).
     *
     * Return type is a union because the track tabs return
     * `LengthAwarePaginator<int, Track>`, the reposts tab
     * returns `LengthAwarePaginator<int, Repost>`, and the
     * playlists tab returns a Collection. The Blade view
     * narrows on `instanceof \Illuminate\Pagination\
     * LengthAwarePaginator` to choose between `links()`
     * and a plain `count()`.
     *
     * @return LengthAwarePaginator<int, Track>|LengthAwarePaginator<int, Repost>|Collection<int, Playlist>
     */
    #[Computed]
    public function tabContent(): mixed
    {
        $authId = Auth::id();
        // PHPStan's view of `Auth::id()` is `int|string|null`
        // (the Authenticatable contract uses a generic TKey),
        // but our User model keys are always int. Coerce so
        // the `repostedTracks` parameter type is honoured.
        $authIdInt = $authId === null ? null : (int) $authId;
        $isOwner = $authIdInt === $this->user->id;

        return match ($this->tab) {
            'popular-tracks' => $this->popularTracks($isOwner),
            'tracks' => $this->ownTracks($isOwner),
            'reposts' => $this->repostedTracks($authIdInt),
            'sets' => $this->ownedPlaylists(),
            // 'albums' and the default "All" share the
            // own-tracks data layer for now. Albums is a
            // placeholder; All is "all of the user's
            // tracks" today and may merge in reposts in a
            // future iteration.
            default => $this->ownTracks($isOwner),
        };
    }

    /**
     * The user's own tracks, newest first. Used by the
     * default "All" tab and the "Tracks" tab.
     *
     * @return LengthAwarePaginator<int, Track>
     */
    private function ownTracks(bool $isOwner): LengthAwarePaginator
    {
        $query = $this->user->tracks()->with('user:id,name,username,avatar_path');

        if (! $isOwner) {
            $query->where('is_public', true);
        }

        return $query->latest('created_at')->paginate(self::PER_PAGE);
    }

    /**
     * The user's own tracks ordered by likes_count desc. A
     * proxy for "popular" -- listen count would be a more
     * direct signal, but the listen table isn't yet
     * populated for new users so likes is the more
     * reliable surface. If both end up being tracked, the
     * sort key can become a weighted score without
     * changing the URL.
     *
     * @return LengthAwarePaginator<int, Track>
     */
    private function popularTracks(bool $isOwner): LengthAwarePaginator
    {
        $query = $this->user->tracks()->with('user:id,name,username,avatar_path');

        if (! $isOwner) {
            $query->where('is_public', true);
        }

        return $query
            ->orderByDesc('likes_count')
            ->orderByDesc('created_at')
            ->paginate(self::PER_PAGE);
    }

    /**
     * Tracks the user has reposted. The Repost model is
     * the source of truth (so a deleted repost drops out
     * automatically), and we load the track + uploader in
     * one query.
     *
     * The paginator items are Repost models, not Track
     * models -- the view reads `$repost->track->title`
     * off each item so the order reflects when the user
     * reposted it, not when the track was uploaded.
     *
     * @return LengthAwarePaginator<int, Repost>
     */
    private function repostedTracks(?int $authId): LengthAwarePaginator
    {
        $query = $this->user->reposts()->with('track.user:id,name,username,avatar_path');

        // The viewer is always allowed to see the user's
        // own reposts. Reposts of private tracks should
        // still 404 for non-owners (the visibility rule
        // matches the track page: a private track is
        // private regardless of who reposted it).
        if ($authId !== $this->user->id) {
            $query->whereHas('track', fn ($q) => $q->where('is_public', true));
        }

        $paginator = $query->latest('reposts.created_at')->paginate(self::PER_PAGE);

        // Materialise the track relation so the view can
        // iterate `$paginator as $repost` and read
        // `$repost->track->title`. The paginator items
        // are still Repost models; the view knows how to
        // read the track off each one.
        return $paginator;
    }

    /**
     * The user's owned playlists, newest first. Returned
     * as a plain Collection rather than a paginator --
     * users tend to have a small number of playlists
     * (single digits in the MVP) and SoundCloud's profile
     * page renders them in a single column without page
     * numbers.
     *
     * @return Collection<int, Playlist>
     */
    private function ownedPlaylists(): Collection
    {
        return $this->user->playlists()
            ->withCount('tracks')
            ->latest('created_at')
            ->get();
    }

    #[Computed]
    public function isFollowing(): bool
    {
        $authId = Auth::id();

        // Auth::id() is generically typed as int|string|null
        // by the Authenticatable contract; our User PK is
        // always int. Coerce so the where('follower_id', ...)
        // parameter matches and PHPStan is happy.
        $authIdInt = $authId === null ? null : (int) $authId;

        if ($authIdInt === null || $authIdInt === $this->user->id) {
            return false;
        }

        return $this->user->followers()->where('follower_id', $authIdInt)->exists();
    }

    public function toggleFollow(): void
    {
        if (Auth::id() === null) {
            return;
        }

        (new ToggleFollow)->toggle($this->user);

        // The Follow model's `created` / `deleted` event
        // issues an `UPDATE users SET followers_count = ...` on
        // the DB but doesn't update the in-memory $this->user
        // instance. The view reads `{{ $user->followers_count }}`
        // directly, so without a refresh the count lags by one
        // cycle (follow shows 0, unfollow shows 1).
        $this->user->refresh();
        unset($this->isFollowing);
    }

    /**
     * Toggle the viewer's like on a track from the
     * SoundCloud-style track card. Mirrors the
     * implementation on `App\Livewire\Tracks\Show`:
     * delegate to the action, then invalidate the
     * `tabContent` computed so the next render re-queries
     * the DB and picks up the updated counter.
     *
     * The action's Like model event also updates
     * `tracks.likes_count` via `increment()` / `decrement()`,
     * but the in-memory Track model that the paginator
     * holds is a different Eloquent instance -- it doesn't
     * see the model's event fire. Unsetting the computed
     * forces a re-query on the next access, which is the
     * simplest way to keep the view in sync without
     * walking the paginator's collection.
     */
    public function toggleLike(int $trackId): void
    {
        if (Auth::id() === null) {
            return;
        }

        $track = Track::find($trackId);
        if ($track === null) {
            return;
        }

        (new ToggleTrackLikeAction)->toggle($track);
        unset($this->tabContent);
        unset($this->likedTrackIds);
    }

    /**
     * Toggle the viewer's repost on a track from the
     * SoundCloud-style track card. Self-reposts are
     * blocked at the action layer (and at the button
     * level via the `disabled` attribute when the
     * viewer is the track's owner); the guard here is
     * defence in depth in case a hand-crafted call
     * bypasses the disabled state.
     */
    public function toggleRepost(int $trackId): void
    {
        $authId = Auth::id();
        if ($authId === null) {
            return;
        }

        $track = Track::find($trackId);
        if ($track === null) {
            return;
        }

        if ($track->user_id === $authId) {
            return;
        }

        (new ToggleRepostAction)->toggle($track);
        unset($this->tabContent);
        unset($this->repostedTrackIds);
    }

    /**
     * Post a comment on a track from the
     * SoundCloud-style track card's inline
     * comment form. The form sits at the
     * bottom of every card and lets the
     * viewer write a comment without leaving
     * the profile page.
     *
     * The action layer
     * (`App\Livewire\Actions\PostComment`)
     * enforces:
     *   - auth (guests get a
     *     `ValidationException` on
     *     `body` saying "You must be
     *     signed in to comment");
     *   - body presence + length
     *     (`required`, `min:1`,
     *     `max:2000`, matching the
     *     track-page composer);
     *   - the Comment model's
     *     `created` event
     *     automatically increments
     *     `tracks.comments_count`.
     *
     * The card-side form
     * (`<form>` at the bottom of
     * `track-card-soundcloud.blade.php`)
     * already disables the submit button
     * when the input is empty, so the
     * `required` rule is belt-and-braces.
     *
     * We unset `tabContent` so the next
     * access re-queries the paginator
     * and picks up the incremented
     * `comments_count` for the card the
     * comment was posted on. The
     * `likedTrackIds` / `repostedTrackIds`
     * caches don't need invalidating
     * because the comment action doesn't
     * touch likes or reposts.
     *
     * The track-page composer's
     * `postComment` is intentionally NOT
     * reused here: the card form is a
     * single-line text input (no
     * auto-expand, no @ mention
     * autocomplete, no timestamp pill),
     * and the track-page method accepts
     * an optional `$timestampMs` for
     * the "▶ 2:42" pill. Calling the
     * track-page method with `null`
     * would technically work, but a
     * dedicated method makes the
     * contract explicit and the test
     * surface smaller.
     */
    public function postCommentFromCard(int $trackId, string $body): void
    {
        $authId = Auth::id();
        if ($authId === null) {
            // Guest submissions shouldn't
            // happen because the form is
            // hidden for guests in the
            // view, but defend in depth
            // against a hand-crafted call.
            throw ValidationException::withMessages([
                'body' => [__('You must be signed in to comment.')],
            ]);
        }

        $track = Track::find($trackId);
        if ($track === null) {
            throw ValidationException::withMessages([
                'body' => [__('Track not found.')],
            ]);
        }

        (new PostCommentAction)->post($track, $body);

        unset($this->tabContent);
    }

    /**
     * IDs of tracks the current viewer has liked. The
     * SoundCloud-style track card uses this to switch
     * the heart icon between outline and filled and
     * to colour the like button rose. Returns `null`
     * for guests (the view falls back to "not liked"
     * for every card and disables the button).
     *
     * The list is computed once per request and
     * invalidated by `toggleLike()`.
     *
     * @return list<int>|null
     */
    #[Computed]
    public function likedTrackIds(): ?array
    {
        $authId = Auth::id();
        if ($authId === null) {
            return null;
        }

        return array_values(Like::query()
            ->where('user_id', $authId)
            ->pluck('track_id')
            ->map(fn ($id): int => (int) $id)
            ->all());
    }

    /**
     * IDs of tracks the current viewer has reposted.
     * Mirrors `likedTrackIds` (same shape, same
     * invalidation pattern via `toggleRepost`).
     *
     * @return list<int>|null
     */
    #[Computed]
    public function repostedTrackIds(): ?array
    {
        $authId = Auth::id();
        if ($authId === null) {
            return null;
        }

        return array_values(Repost::query()
            ->where('user_id', $authId)
            ->pluck('track_id')
            ->map(fn ($id): int => (int) $id)
            ->all());
    }

    public function render(): View
    {
        $authId = Auth::id();
        $authIdInt = $authId === null ? null : (int) $authId;

        return view('livewire.profiles.show', [
            'tabs' => self::TABS,
            'isOwner' => $authIdInt === $this->user->id,
            'authId' => $authIdInt,
        ]);
    }
}
