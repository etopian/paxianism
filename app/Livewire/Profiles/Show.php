<?php

declare(strict_types=1);

namespace App\Livewire\Profiles;

use App\Concerns\InteractsWithTrackPromotion;
use App\Livewire\Actions\CreateEvent;
use App\Livewire\Actions\CreatePlaylist;
use App\Livewire\Actions\ManagePlaylistTracks;
use App\Livewire\Actions\PostComment as PostCommentAction;
use App\Livewire\Actions\ToggleFollow;
use App\Livewire\Actions\ToggleRepost as ToggleRepostAction;
use App\Livewire\Actions\ToggleTrackLike as ToggleTrackLikeAction;
use App\Livewire\Actions\UpdateEvent;
use App\Livewire\Actions\UpdateProfile;
use App\Models\Event;
use App\Models\Like;
use App\Models\Playlist;
use App\Models\Repost;
use App\Models\Track;
use App\Models\User;
use App\Rules\SupportedImageMime;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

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
 *   - /u/{username}/albums         "Albums"   the user's albums (a
 *                                                release: a fixed
 *                                                tracklist with a
 *                                                cover and a release
 *                                                date).
 *   - /u/{username}/sets           "Playlists" owned playlists (the
 *                                                curations -- the
 *                                                albums are NOT in
 *                                                here).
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
 * @property-read Collection<int, Track> $playlistTrackResults
 * @property-read Collection<int, Track> $playlistPickedTracks
 */
#[Layout('layouts.landing')]
#[Title('Profile')]
class Show extends Component
{
    use InteractsWithTrackPromotion, WithFileUploads;

    #[Locked]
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
        'articles' => ['slug' => 'articles', 'label' => 'Articles', 'url' => 'articles'],
        'events' => ['slug' => 'events', 'label' => 'Events', 'url' => 'events'],
        'reposts' => ['slug' => 'reposts', 'label' => 'Reposts', 'url' => 'reposts'],
    ];

    private const PER_PAGE = 12;

    public function mount(User $user, ?string $tab = null): void
    {
        // The roles are eager-loaded: the profile header shows the
        // "Artist" badge, and a lazy load would add a query to every
        // profile view.
        $this->user = $user->loadMissing('roles:id,name');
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
     * @return LengthAwarePaginator<int, Track>|LengthAwarePaginator<int, Repost>|Collection<int, Playlist>|Collection<int, Event>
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
            'albums' => $this->ownedAlbums(),
            'events' => $this->ownedEvents(),
            // The default "All" is "all of the user's tracks"
            // today and may merge in reposts in a future
            // iteration.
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
        } else {
            // The OWNER sees their own tracks that are still being
            // processed. The `processed` global scope hides them
            // from every feed, but the profile's "Tracks N" counter
            // counts them -- so without this the profile said
            // "Tracks 3" and listed NOTHING.
            //
            // The card renders a placeholder instead of a waveform
            // for a track that has no peaks yet (the card's
            // `loadFailed` state), so the row is not broken.
            $query->withoutGlobalScope('processed');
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
        // `whereHas('track')` keeps the reposts whose track is not
        // VISIBLE out of the list: a track that is still being
        // processed is hidden by the `processed` global scope, and
        // the eager load then hands the view a NULL track (the
        // card reads `$track->id` and crashed on it).
        $query = $this->user->reposts()
            ->with('track.user:id,name,username,avatar_path')
            ->whereHas('track');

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
        return Playlist::query()
            ->where('user_id', $this->user->id)
            // The scope: a playlist is a curation, NOT an album.
            ->playlists()
            ->withCount('tracks')
            // The playlist URL carries the owner's username, so the
            // view needs the relation -- eager-load it instead of
            // lazy-loading it once per row.
            ->with('user:id,name,username')
            ->latest('created_at')
            ->get();
    }

    /**
     * The user's albums (the releases), newest first.
     *
     * An album is a playlist row with the `is_album` flag, so it
     * carries the same cover, the same tracks and the same
     * visibility as a playlist.
     *
     * @return Collection<int, Playlist>
     */
    private function ownedAlbums(): Collection
    {
        return Playlist::query()
            ->where('user_id', $this->user->id)
            // The scope: an album is a release.
            ->albums()
            ->withCount('tracks')
            // The album URL carries the owner's username, so the
            // view needs the relation -- eager-load it instead of
            // lazy-loading it once per row.
            ->with('user:id,name,username')
            ->latest('created_at')
            ->get();
    }

    /**
     * The events the user announced, soonest first.
     *
     * The list is split in two by the view: the upcoming events
     * (the ones you can still go to) and the past ones (the
     * archive). A private event is a reminder for its owner --
     * it never shows on the public tab.
     *
     * @return Collection<int, Event>
     */
    private function ownedEvents(): Collection
    {
        return $this->user->events()
            ->where('is_public', true)
            ->orderBy('starts_at')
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

    // -----------------------------------------------------------------
    // Edit profile modal (owner only)
    // -----------------------------------------------------------------
    //
    // The owner of the profile can open a Flux modal
    // that mirrors the settings-page profile form:
    // display name, location, profile image (avatar),
    // and banner image. The same `UpdateProfile` action
    // is used as the settings page so the validation
    // shape and side-effects (file storage, deletion of
    // the old file, etc.) stay in one place.
    //
    // The `?edit=1` query-string deep-link from the
    // settings page (or a future "Edit profile" entry
    // point) is handled in `mount()` -- it just calls
    // `openEditProfileModal()` for an owner who arrived
    // with the flag set.
    //
    // State mirrors the input shape: name + location
    // are strings (location is optional), avatar +
    // banner are nullable `WithFileUploads` slots
    // (null when the user hasn't picked a new file),
    // and `removeBanner` is the boolean flag for the
    // "Remove current banner" checkbox.

    public bool $showEditProfileModal = false;

    public string $editName = '';

    public ?string $editLocation = null;

    public mixed $editAvatar = null;

    public mixed $editBanner = null;

    public bool $removeBanner = false;

    /**
     * Open the edit profile modal and pre-fill the
     * form with the user's current values. Owner-only:
     * a non-owner hitting this method (e.g. via a
     * hand-crafted Livewire call) is a no-op.
     */
    public function openEditProfileModal(): void
    {
        if (Auth::id() === null || Auth::id() !== $this->user->id) {
            return;
        }

        $this->editName = $this->user->name;
        $this->editLocation = $this->user->location;
        $this->editAvatar = null;
        $this->editBanner = null;
        $this->removeBanner = false;
        $this->resetErrorBag();
        $this->showEditProfileModal = true;
    }

    /**
     * Close the modal and clear the form state. Called
     * on cancel and after a successful save.
     */
    public function closeEditProfileModal(): void
    {
        $this->showEditProfileModal = false;
        $this->editName = '';
        $this->editLocation = null;
        $this->editAvatar = null;
        $this->editBanner = null;
        $this->removeBanner = false;
        $this->resetErrorBag();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function profileEditRules(): array
    {
        $avatarMaxKb = (int) ceil(((int) config('media.avatar.max_bytes')) / 1024);
        $bannerMaxKb = (int) ceil(((int) config('media.banner.max_bytes')) / 1024);

        return [
            'editName' => ['required', 'string', 'min:1', 'max:255'],
            'editLocation' => ['nullable', 'string', 'max:120'],
            'editAvatar' => ['nullable', 'file', 'max:'.$avatarMaxKb, new SupportedImageMime],
            'editBanner' => ['nullable', 'file', 'max:'.$bannerMaxKb, new SupportedImageMime],
            'removeBanner' => ['boolean'],
        ];
    }

    /**
     * Persist the edit form. Validates, dispatches to
     * `UpdateProfile`, refreshes the in-memory model
     * (so the header re-renders with the new name /
     * location / avatar / banner), and closes the
     * modal. Owner-only -- the action also enforces
     * this via the User policy, but a defence-in-depth
     * check at the entry point keeps the response
     * snappy for hand-crafted Livewire calls.
     */
    public function saveProfileEdit(): void
    {
        if (Auth::id() === null || Auth::id() !== $this->user->id) {
            return;
        }

        $validated = $this->validate($this->profileEditRules());

        (new UpdateProfile)->update($this->user, [
            'name' => $validated['editName'],
            'location' => $validated['editLocation'] ?? null,
            'avatar' => $validated['editAvatar'] ?? null,
            'banner' => $validated['editBanner'] ?? null,
            'removeBanner' => (bool) ($validated['removeBanner'] ?? false),
        ]);

        // Refresh so the page's header (name, location,
        // avatar, banner) reflects the new values
        // without a full page reload.
        $this->user->refresh();

        $this->closeEditProfileModal();
    }

    // -----------------------------------------------------------------
    // Create playlist / album modal (owner only)
    // -----------------------------------------------------------------
    //
    // The profile's "Playlists" and "Albums" tabs create their rows
    // through this modal -- no separate page and no redirect. The
    // fields are the playlist itself (title, description, privacy)
    // plus the release date, which only an album carries.
    //
    // The cover (the banner) is edited on the playlist's own page,
    // so the modal stays small.

    public bool $showPlaylistModal = false;

    /**
     * Is the modal creating an ALBUM (a release) rather than a
     * playlist (a curation)? The flavour decides the wording, the
     * release-date field and the row's `is_album` flag.
     */
    public bool $creatingAlbum = false;

    public string $playlistTitle = '';

    public string $playlistDescription = '';

    public bool $playlistIsPublic = true;

    public string $playlistReleaseDate = '';

    /**
     * The cropped banner (the cover). A Livewire temporary
     * upload until the playlist is saved.
     */
    public mixed $playlistBanner = null;

    /**
     * The tracks the owner picked for the new playlist, in the
     * order they picked them. The ids are untrusted input: the
     * server checks that every one of them is a public track
     * before it is attached.
     *
     * @var list<int>
     */
    public array $playlistTrackIds = [];

    /**
     * The search query of the "add a track" picker.
     */
    public string $playlistTrackSearch = '';

    /**
     * Open the "create playlist" (or "create album") modal.
     * Owner-only: a non-owner hitting this method (e.g. through a
     * hand-crafted Livewire call) is a no-op.
     *
     * @param  bool  $album  True for an album, false for a playlist.
     */
    public function openPlaylistModal(bool $album = false): void
    {
        if (! $this->isOwner()) {
            return;
        }

        $this->resetPlaylistForm();
        $this->creatingAlbum = $album;
        $this->resetErrorBag();
        $this->showPlaylistModal = true;
    }

    /**
     * Close the modal and clear the form state.
     */
    public function closePlaylistModal(): void
    {
        $this->showPlaylistModal = false;
        $this->resetPlaylistForm();
    }

    /**
     * Create the playlist (or the album). Validates, writes it
     * through the `CreatePlaylist` action and closes the modal.
     *
     * The list under the tab is re-read on the next render, so the
     * new row shows up right away.
     */
    public function savePlaylist(): void
    {
        if (! $this->isOwner()) {
            return;
        }

        $validated = $this->validate($this->playlistRules());

        // The flavour is read BEFORE the form is reset.
        $isAlbum = $this->creatingAlbum;

        try {
            $playlist = (new CreatePlaylist)->create([
                'title' => $validated['playlistTitle'],
                'description' => $validated['playlistDescription'] ?? null,
                'is_public' => (bool) ($validated['playlistIsPublic'] ?? true),
                'is_album' => $isAlbum,
                'release_date' => $isAlbum ? ($validated['playlistReleaseDate'] ?? null) : null,
                'banner' => $validated['playlistBanner'] ?? null,
            ]);
        } catch (ValidationException $exception) {
            // The action refuses a title that is too long and the
            // throttle refuses a burst of creates. Both messages
            // arrive with a key that is not a field of this form
            // (`title`, `throttle`), so they are moved to the title
            // field -- otherwise the user would see nothing.
            throw ValidationException::withMessages([
                'playlistTitle' => $exception->validator->errors()->first() ?: $exception->getMessage(),
            ]);
        }

        // The tracks the owner picked in the modal go in with the
        // playlist, in the order they picked them.
        $tracks = $this->playlistPickedTracks();

        if ($tracks->isNotEmpty()) {
            (new ManagePlaylistTracks)->addMany($playlist, array_values($tracks->all()));
        }

        $this->closePlaylistModal();

        Flux::toast(
            variant: 'success',
            text: $isAlbum
                ? __('Your album has been created.')
                : __('Your playlist has been created.'),
        );
    }

    /**
     * Add a track to the new playlist. Only PUBLIC tracks can go
     * into a playlist, and the same track is never added twice.
     */
    public function addPlaylistTrack(int $trackId): void
    {
        if (! $this->isOwner()) {
            return;
        }

        $track = Track::query()->where('is_public', true)->find($trackId);

        if ($track === null) {
            return;
        }

        if (! in_array($track->id, $this->playlistTrackIds, true)) {
            $this->playlistTrackIds[] = $track->id;
        }

        $this->unsetPlaylistTrackCaches();
    }

    /**
     * Take a track out of the new playlist.
     */
    public function removePlaylistTrack(int $trackId): void
    {
        if (! $this->isOwner()) {
            return;
        }

        $this->playlistTrackIds = array_values(array_filter(
            $this->playlistTrackIds,
            fn (int $id): bool => $id !== $trackId,
        ));

        $this->unsetPlaylistTrackCaches();
    }

    /**
     * The new order of the picked tracks. The drag & drop list
     * sends the whole list of ids -- an id that was never picked
     * is ignored.
     *
     * @param  list<int|string>  $order
     */
    public function setPlaylistTrackOrder(array $order): void
    {
        if (! $this->isOwner()) {
            return;
        }

        $picked = array_map('intval', $this->playlistTrackIds);
        $new = [];

        foreach ($order as $id) {
            $id = (int) $id;

            if (in_array($id, $picked, true) && ! in_array($id, $new, true)) {
                $new[] = $id;
            }
        }

        // A track that the list forgot keeps its place at the
        // end -- a track can never silently disappear.
        foreach ($picked as $id) {
            if (! in_array($id, $new, true)) {
                $new[] = $id;
            }
        }

        $this->playlistTrackIds = $new;

        $this->unsetPlaylistTrackCaches();

        // The drag & drop list keeps its own copy of the order
        // (Alpine state), so it has to be told about the new one.
        $this->dispatch('playlist-order-saved', order: $new);
    }

    /**
     * The permalink the new playlist will get. It is a PREVIEW:
     * the slug is derived from the title, but the model adds a
     * suffix when the slug is already taken -- so the copy
     * button stays hidden until the playlist is saved.
     */
    public function playlistPermalinkPreview(): string
    {
        $slug = Str::slug($this->playlistTitle) ?: 'playlist';

        return route($this->creatingAlbum ? 'albums.show' : 'playlists.show', [
            'user' => $this->user->username,
            'playlist' => $slug,
        ]);
    }

    /**
     * The public tracks the picker offers. The tracks that are
     * already picked are left out.
     *
     * @return Collection<int, Track>
     */
    #[Computed]
    public function playlistTrackResults(): Collection
    {
        $query = trim($this->playlistTrackSearch);

        if ($query === '') {
            return new Collection;
        }

        return Track::query()
            ->where('is_public', true)
            ->where('title', 'like', '%'.$query.'%')
            ->whereNotIn('id', $this->playlistTrackIds)
            ->with('user:id,name,username,avatar_path')
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();
    }

    /**
     * The tracks the owner picked, in order.
     *
     * @return Collection<int, Track>
     */
    #[Computed]
    public function playlistPickedTracks(): Collection
    {
        if ($this->playlistTrackIds === []) {
            return new Collection;
        }

        $tracks = Track::query()
            ->where('is_public', true)
            ->whereIn('id', $this->playlistTrackIds)
            ->with('user:id,name,username,avatar_path')
            ->get()
            ->keyBy('id');

        // The picked order wins over the database order.
        $ordered = new Collection;

        foreach ($this->playlistTrackIds as $id) {
            $track = $tracks->get($id);

            if ($track !== null) {
                $ordered->push($track);
            }
        }

        return $ordered;
    }

    /**
     * The picked tracks are rendered by the server, so the
     * computed caches have to go when the list changes.
     */
    private function unsetPlaylistTrackCaches(): void
    {
        unset($this->playlistTrackResults, $this->playlistPickedTracks);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function playlistRules(): array
    {
        $bannerMaxKb = (int) ceil(((int) config('media.banner.max_bytes')) / 1024);

        return [
            'playlistTitle' => ['required', 'string', 'min:1', 'max:255'],
            'playlistDescription' => ['nullable', 'string', 'max:2000'],
            'playlistReleaseDate' => ['nullable', 'date_format:Y-m-d'],
            'playlistIsPublic' => ['boolean'],
            'playlistBanner' => ['nullable', 'file', 'max:'.$bannerMaxKb, new SupportedImageMime],
        ];
    }

    /**
     * Clear every field of the playlist form.
     */
    private function resetPlaylistForm(): void
    {
        $this->playlistTitle = '';
        $this->playlistDescription = '';
        $this->playlistIsPublic = true;
        $this->playlistReleaseDate = '';
        $this->playlistTrackSearch = '';
        $this->playlistTrackIds = [];
        $this->playlistBanner = null;

        $this->unsetPlaylistTrackCaches();
    }

    // -----------------------------------------------------------------
    // Add event modal (owner only)
    // -----------------------------------------------------------------
    //
    // An artist announces their dates from their own profile:
    // the "Add event" button next to "Write article" opens this
    // modal. The fields are the event itself (what, where, when),
    // and the row is written by the `CreateEvent` action.
    //
    // The dates are plain strings in the `Y-m-d\TH:i` shape a
    // `datetime-local` input posts -- the action parses them.

    public bool $showEventModal = false;

    /**
     * The event the modal is editing, or NULL when it creates
     * a new one.
     */
    public ?int $editingEventId = null;

    public string $eventTitle = '';

    public string $eventVenue = '';

    public string $eventCity = '';

    public string $eventCountry = '';

    public string $eventStartsAt = '';

    public string $eventEndsAt = '';

    public string $eventDescription = '';

    public string $eventTicketUrl = '';

    public bool $eventIsPublic = true;

    /**
     * Open the "Add event" modal. Owner-only: a non-owner
     * hitting this method (e.g. via a hand-crafted Livewire
     * call) is a no-op.
     */
    public function openEventModal(): void
    {
        if (! $this->isOwner()) {
            return;
        }

        $this->resetEventForm();
        $this->editingEventId = null;
        $this->resetErrorBag();
        $this->showEventModal = true;
    }

    /**
     * Open the modal on an existing event, with the form
     * pre-filled. Owner-only, and only for an event that
     * belongs to this profile -- an id of somebody else's event
     * is ignored.
     */
    public function openEditEventModal(int $eventId): void
    {
        if (! $this->isOwner()) {
            return;
        }

        $event = Event::query()
            ->where('user_id', $this->user->id)
            ->find($eventId);

        if ($event === null) {
            return;
        }

        $this->editingEventId = $event->id;
        $this->eventTitle = $event->title;
        $this->eventVenue = (string) $event->venue;
        $this->eventCity = (string) $event->city;
        $this->eventCountry = (string) $event->country;
        $this->eventStartsAt = $event->starts_at->format('Y-m-d\TH:i');
        $this->eventEndsAt = $event->ends_at?->format('Y-m-d\TH:i') ?? '';
        $this->eventDescription = (string) $event->description;
        $this->eventTicketUrl = (string) $event->ticket_url;
        $this->eventIsPublic = (bool) $event->is_public;
        $this->resetErrorBag();
        $this->showEventModal = true;
    }

    /**
     * Close the modal and clear the form state.
     */
    public function closeEventModal(): void
    {
        $this->showEventModal = false;
        $this->editingEventId = null;
        $this->resetEventForm();
    }

    /**
     * Announce the event. Validates, writes it through the
     * `CreateEvent` action and closes the modal.
     *
     * The list under the tab is re-read on the next render, so
     * the new event shows up right away.
     */
    public function saveEvent(): void
    {
        if (! $this->isOwner()) {
            return;
        }

        $validated = $this->validate($this->eventRules());

        $payload = [
            'title' => $validated['eventTitle'],
            'venue' => $validated['eventVenue'] ?? null,
            'city' => $validated['eventCity'] ?? null,
            'country' => $validated['eventCountry'] ?? null,
            'starts_at' => $validated['eventStartsAt'],
            'ends_at' => $validated['eventEndsAt'] ?? null,
            'description' => $validated['eventDescription'] ?? null,
            'ticket_url' => $validated['eventTicketUrl'] ?? null,
            'is_public' => (bool) ($validated['eventIsPublic'] ?? true),
        ];

        if ($this->editingEventId !== null) {
            $event = Event::query()
                ->where('user_id', $this->user->id)
                ->find($this->editingEventId);

            if ($event === null) {
                $this->closeEventModal();

                return;
            }

            (new UpdateEvent)->update($event, $payload);

            $this->closeEventModal();

            Flux::toast(
                variant: 'success',
                text: __('Your event has been updated.'),
            );

            return;
        }

        (new CreateEvent)->create($payload);

        $this->closeEventModal();

        Flux::toast(
            variant: 'success',
            text: __('Your event has been announced.'),
        );
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function eventRules(): array
    {
        return [
            'eventTitle' => ['required', 'string', 'min:1', 'max:255'],
            'eventVenue' => ['nullable', 'string', 'max:255'],
            'eventCity' => ['nullable', 'string', 'max:120'],
            'eventCountry' => ['nullable', 'string', 'max:120'],
            'eventStartsAt' => ['required', 'date_format:Y-m-d\TH:i'],
            'eventEndsAt' => [
                'nullable',
                'date_format:Y-m-d\TH:i',
                // The end cannot be before the start. This is a
                // cross-field rule, so it lives here (the
                // action checks it again as a defence in depth,
                // for callers that skip the component).
                function (string $attribute, mixed $value, callable $fail): void {
                    if (! is_string($value) || $value === '' || $this->eventStartsAt === '') {
                        return;
                    }

                    $ends = Carbon::createFromFormat('Y-m-d\TH:i', $value);
                    $starts = Carbon::createFromFormat('Y-m-d\TH:i', $this->eventStartsAt);

                    if ($ends === null || $starts === null) {
                        return;
                    }

                    if ($ends->lessThan($starts)) {
                        $fail(__('The event cannot end before it starts.'));
                    }
                },
            ],
            'eventDescription' => ['nullable', 'string', 'max:2000'],
            'eventTicketUrl' => ['nullable', 'string', 'url', 'max:2048'],
            'eventIsPublic' => ['boolean'],
        ];
    }

    /**
     * Clear every field of the event form.
     */
    private function resetEventForm(): void
    {
        $this->eventTitle = '';
        $this->eventVenue = '';
        $this->eventCity = '';
        $this->eventCountry = '';
        $this->eventStartsAt = '';
        $this->eventEndsAt = '';
        $this->eventDescription = '';
        $this->eventTicketUrl = '';
        $this->eventIsPublic = true;
    }

    /**
     * Is the signed-in user the owner of this profile?
     */
    private function isOwner(): bool
    {
        $authId = Auth::id();

        return $authId !== null && (int) $authId === (int) $this->user->id;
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
