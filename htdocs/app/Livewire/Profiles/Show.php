<?php

declare(strict_types=1);

namespace App\Livewire\Profiles;

use App\Concerns\InteractsWithTrackPromotion;
use App\Enums\PersonaType;
use App\Livewire\Actions\CreateEvent;
use App\Livewire\Actions\CreatePlaylist;
use App\Livewire\Actions\ManagePlaylistTracks;
use App\Livewire\Actions\PostComment as PostCommentAction;
use App\Livewire\Actions\ToggleFollow;
use App\Livewire\Actions\ToggleRepost as ToggleRepostAction;
use App\Livewire\Actions\ToggleTrackLike as ToggleTrackLikeAction;
use App\Livewire\Actions\UpdateEvent;
use App\Livewire\Actions\UpdatePersona;
use App\Models\Event;
use App\Models\Like;
use App\Models\Persona;
use App\Models\Playlist;
use App\Models\Repost;
use App\Models\Service;
use App\Models\Track;
use App\Rules\SupportedImageMime;
use App\Support\ActingPersona;
use App\Support\Seo;
use App\Support\SeoContext;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/**
 * Public PERSONA profile -- the page behind `/p/{slug}`. Both authed
 * and guest visitors see the same page; only the follow button is
 * conditional.
 *
 * A persona is the public identity; the accounts that manage it are
 * never on the page. "Owner" means "a manager of this persona" from
 * here on: what a visitor may DO on the page follows the visitor's
 * persona role (`PersonaRole`), not the account they signed in with.
 *
 * Privacy: private tracks are hidden from everyone except the
 * persona's managers. On a manager's own view, both public and
 * private tracks are shown. The follow action follows personas, so
 * it is a no-op for guests and for the active persona viewing its
 * own profile.
 *
 * The page has a SoundCloud-style tab bar driven by the optional
 * `tab` route segment:
 *
 *   - /p/{slug}                    "All"      mixed feed (today:
 *                                                own tracks; future
 *                                                work: own tracks +
 *                                                reposts merged by
 *                                                date).
 *   - /p/{slug}/popular-tracks     "Popular"  own tracks ordered by
 *                                                likes_count desc.
 *   - /p/{slug}/tracks             "Tracks"   own tracks ordered by
 *                                                created_at desc
 *                                                (same shape as "All"
 *                                                for now, separate
 *                                                route so the data
 *                                                layer can diverge
 *                                                later without a
 *                                                migration).
 *   - /p/{slug}/albums             "Albums"   the persona's albums (a
 *                                                release: a fixed
 *                                                tracklist with a
 *                                                cover and a release
 *                                                date).
 *   - /p/{slug}/sets               "Playlists" owned playlists (the
 *                                                curations -- the
 *                                                albums are NOT in
 *                                                here).
 *   - /p/{slug}/reposts            "Reposts"  tracks the persona has
 *                                                reposted.
 *
 * The route's `where('tab', ...)` constraint means a misspelled
 * segment 404s before reaching the component, so `$tab` is always
 * one of the known values (or null for the default "All" view).
 *
 * @property-read LengthAwarePaginator<int, Track>|LengthAwarePaginator<int, Track&object{pivot: Pivot}>|Collection<int, Playlist> $tabContent
 * @property-read string|null $activeTab
 * @property-read array<string, array{slug: string|null, label: string, url: string|null}> $visibleTabs
 * @property-read bool $isFollowing
 * @property-read Collection<int, Track> $playlistTrackResults
 * @property-read Collection<int, Track> $playlistPickedTracks
 * @property-read array{albums: int, playlists: int, services: int, events: int} $aboutCounts
 */
#[Layout('layouts.landing')]
#[Title('Profile')]
class Show extends Component
{
    // `WithPagination`: every paginated tab (tracks /
    // popular-tracks / reposts) navigates through Livewire's
    // `gotoPage` -- an AJAX round trip that re-renders the list in
    // place instead of a full page load. The page number travels
    // in the URL (`?page=N`), so the page can be reloaded and its
    // link shared. Tab switches are real navigations, so each one
    // starts a fresh component on page 1.
    use InteractsWithTrackPromotion, WithFileUploads;
    use WithPagination;

    #[Locked]
    public Persona $persona;

    /**
     * The SERVICE shown in the tab, when the
     * URL is a service page
     * (`/p/{slug}/services/{service}` -- the
     * `services.show` route renders THIS
     * component with the service bound). Null
     * on the plain profile pages; the tab
     * content branch swaps the services listing
     * for the read view when it is set.
     */
    #[Locked]
    public ?Service $service = null;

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
        'services' => ['slug' => 'services', 'label' => 'Services', 'url' => 'services'],
        'events' => ['slug' => 'events', 'label' => 'Events', 'url' => 'events'],
        'reposts' => ['slug' => 'reposts', 'label' => 'Reposts', 'url' => 'reposts'],
    ];

    private const PER_PAGE = 12;

    /**
     * The tabs that list the persona's OWN tracks. The profile
     * search filters exactly these; the box takes the visitor to
     * the Tracks tab when they type on any other one.
     */
    private const TRACK_TABS = ['all', 'popular-tracks', 'tracks'];

    /**
     * The profile's own TRACK search. It travels in the URL
     * (`?q=...`), so a filtered list can be reloaded and shared
     * like a paginated one. It is therefore untrusted input --
     * it only ever reaches a LIKE on `tracks.title`, never
     * anything that decides visibility (see `ownTracks()`).
     */
    #[Url(as: 'q', except: '')]
    public string $trackSearch = '';

    public function mount(Persona $persona, ?string $tab = null, ?Service $service = null): void
    {
        // A BLOCKED persona is hidden from the public: everybody
        // except its managing accounts and a `moderate-content`
        // holder gets a 404 (not a 403, so the block does not even
        // confirm the persona's existence to a stranger). The
        // owners keep the page so they can see why their content
        // vanished from the feeds.
        // The rule lives in the policy (`PersonaPolicy::view`); the
        // component answers with a 404 (not a 403), so the block does
        // not even confirm the persona's existence to a stranger.
        abort_unless(Gate::forUser(Auth::user())->allows('view', $persona), 404);

        $this->persona = $persona;

        if ($service !== null) {
            // The service page (`services.show`). The service must
            // belong to the persona in the URL (a slug from another
            // persona is a 404 -- URL smuggling must not work), and
            // the visibility rule lives in the policy
            // (`ServicePolicy::view`): a draft is a 404 to anybody
            // who does not manage the persona.
            if ((int) $service->persona_id !== (int) $persona->id) {
                abort(404);
            }

            abort_unless(Gate::forUser(Auth::user())->allows('view', $service), 404);

            $this->service = $service;
            // The service page IS a services-tab page: the header,
            // the tab bar and the Services highlight are the same
            // as on the listing.
            $tab = 'services';
        }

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
     * The tabs this persona SHOWS, in order.
     *
     * An artist can switch sections off (see
     * `App\Support\ProfileSections`); a section that is off is
     * not in the tab bar at all.
     *
     * The LANDING tab ("All") shows the tracks, so it goes with
     * the "Tracks" section: switching the tracks off takes the
     * landing tab with it, and the first visible section takes
     * its place.
     *
     * @return array<string, array{slug: string|null, label: string, url: string|null}>
     */
    #[Computed]
    public function visibleTabs(): array
    {
        $tabs = [];

        foreach (self::TABS as $key => $def) {
            // The key is the slug for every tab but the landing
            // one ("all", whose slug is null).
            $slug = $def['slug'] ?? $key;

            if (! $this->persona->sectionVisible($slug)) {
                continue;
            }

            $tabs[$key] = $def;
        }

        return $tabs;
    }

    /**
     * The active tab key, in the same form as the URL segment
     * (or null for the default "All"). The Blade view uses
     * this to set the `aria-current="page"` attribute on the
     * corresponding tab and to choose which data slice to
     * render below the header.
     *
     * A section the artist switched off is not reachable: the
     * address falls back to the profile itself, and when the
     * landing tab is gone too (because the tracks are hidden) the
     * first visible section takes its place.
     */
    #[Computed]
    public function activeTab(): ?string
    {
        // A service page ALWAYS highlights the Services tab --
        // even when the persona switched the section off (the
        // service link has to land somewhere sensible).
        if ($this->service !== null) {
            return 'services';
        }

        $visible = $this->visibleTabs;

        if ($this->tab !== null && ! array_key_exists($this->tab, $visible)) {
            return $this->firstVisibleSlug($visible);
        }

        if ($this->tab === null && ! array_key_exists('all', $visible)) {
            return $this->firstVisibleSlug($visible);
        }

        return $this->tab;
    }

    /**
     * The slug of the first visible tab (null when the landing tab
     * is the first one, or when nothing is visible at all).
     *
     * @param  array<string, array{slug: string|null, label: string, url: string|null}>  $visible
     */
    private function firstVisibleSlug(array $visible): ?string
    {
        foreach ($visible as $def) {
            return $def['slug'];
        }

        return null;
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
        $isManager = $this->isManager();

        return match ($this->activeTab) {
            'popular-tracks' => $this->popularTracks($isManager),
            'tracks' => $this->ownTracks($isManager),
            'reposts' => $this->repostedTracks($isManager),
            'sets' => $this->ownedPlaylists($isManager),
            'albums' => $this->ownedAlbums($isManager),
            'events' => $this->ownedEvents(),
            // The default "All" is "all of the persona's tracks"
            // today and may merge in reposts in a future
            // iteration.
            default => $this->ownTracks($isManager),
        };
    }

    /**
     * May the viewer EDIT the service shown in
     * the tab? The rule lives in the policy
     * (`ServicePolicy::update`); the partial
     * (`livewire.services.show`) reads this to
     * decide whether the Edit button renders.
     */
    #[Computed]
    public function canEditService(): bool
    {
        $user = Auth::user();

        return $this->service !== null
            && $user !== null
            && Gate::forUser($user)->allows('update', $this->service);
    }

    /**
     * The user's own tracks, newest first. Used by the
     * default "All" tab and the "Tracks" tab.
     *
     * @return LengthAwarePaginator<int, Track>
     */
    private function ownTracks(bool $isManager): LengthAwarePaginator
    {
        $query = $this->persona->tracks()->with('persona:id,name,slug,avatar_path');

        if (! $isManager) {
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
            //
            // The `persona_not_blocked` scope is dropped too: the
            // page is only reachable for a blocked persona by its
            // managers / a reviewer, and THEY must see the content.
            $query->withoutGlobalScope('processed')
                ->withoutGlobalScope('persona_not_blocked');
        }

        // The profile's own track search (the box in the header).
        // It narrows the SAME visibility-filtered query, so a
        // private track can never be conjured into the results by
        // typing its title.
        $like = $this->searchLike();

        if ($like !== null) {
            $query->whereRaw('LOWER(tracks.title) LIKE ?', [mb_strtolower($like)]);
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
    private function popularTracks(bool $isManager): LengthAwarePaginator
    {
        $query = $this->persona->tracks()->with('persona:id,name,slug,avatar_path');

        if (! $isManager) {
            $query->where('is_public', true);
        } else {
            // A manager of a BLOCKED persona may still see the
            // page, so their own tracks must not vanish here
            // either (same as in `ownTracks()`).
            $query->withoutGlobalScope('persona_not_blocked');
        }

        // The search narrows this tab too, so the box keeps its
        // answer when the visitor hops from "Tracks" to "Popular
        // tracks" (the same term, the same visibility rules).
        $like = $this->searchLike();

        if ($like !== null) {
            $query->whereRaw('LOWER(tracks.title) LIKE ?', [mb_strtolower($like)]);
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
    private function repostedTracks(bool $isManager): LengthAwarePaginator
    {
        // `whereHas('track')` keeps the reposts whose track is not
        // VISIBLE out of the list: a track that is still being
        // processed is hidden by the `processed` global scope, and
        // the eager load then hands the view a NULL track (the
        // card reads `$track->id` and crashed on it).
        $query = $this->persona->reposts()
            ->with('track.persona:id,name,slug,avatar_path')
            ->whereHas('track');

        // The persona's managers always see the persona's
        // own reposts. Reposts of private tracks should
        // still 404 for non-managers (the visibility rule
        // matches the track page: a private track is
        // private regardless of who reposted it). A
        // manager of a BLOCKED persona must keep their own
        // reposts too, so the blocked-persona scope is
        // lifted for them -- the page is only reachable
        // for a blocked persona by its managers / a
        // reviewer anyway (see mount()).
        if (! $isManager) {
            $query->whereHas('track', fn ($q) => $q->where('is_public', true));
        } else {
            $query->whereHas('track', fn ($q) => $q->withoutGlobalScope('persona_not_blocked'));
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
    private function ownedPlaylists(bool $isManager): Collection
    {
        $query = Playlist::query()
            ->where('persona_id', $this->persona->id)
            // The scope: a playlist is a curation, NOT an album.
            ->playlists()
            ->withCount('tracks')
            // The playlist URL carries the owner's slug, so the
            // view needs the relation -- eager-load it instead of
            // lazy-loading it once per row.
            ->with('persona:id,name,slug,avatar_path');

        // A PRIVATE playlist is the owner's business only: the row
        // renders its title and cover, so listing it to a visitor
        // would leak exactly what it asks to hide -- and its page
        // 404s for them anyway (the same rule as `ownTracks`).
        if (! $isManager) {
            $query->where('is_public', true);
        }

        return $query->latest('created_at')->get();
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
    private function ownedAlbums(bool $isManager): Collection
    {
        $query = Playlist::query()
            ->where('persona_id', $this->persona->id)
            // The scope: an album is a release.
            ->albums()
            ->withCount('tracks')
            // The album URL carries the owner's slug, so the
            // view needs the relation -- eager-load it instead of
            // lazy-loading it once per row.
            ->with('persona:id,name,slug,avatar_path');

        // A PRIVATE album is hidden the same way -- it is a
        // playlist row, so the same visibility rule applies.
        if (! $isManager) {
            $query->where('is_public', true);
        }

        return $query->latest('created_at')->get();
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
        return $this->persona->events()
            ->where('is_public', true)
            ->orderBy('starts_at')
            ->get();
    }

    #[Computed]
    public function isFollowing(): bool
    {
        $follower = ActingPersona::current();

        if ($follower === null || (int) $follower->id === (int) $this->persona->id) {
            return false;
        }

        return $this->persona->followers()
            ->where('follower_persona_id', $follower->id)
            ->exists();
    }

    public function toggleFollow(): void
    {
        if (Auth::id() === null) {
            return;
        }

        (new ToggleFollow)->toggle($this->persona);

        // The Follow model's `created` / `deleted` event
        // issues an `UPDATE personas SET followers_count = ...` on
        // the DB but doesn't update the in-memory $this->persona
        // instance. The view reads `{{ $persona->followers_count }}`
        // directly, so without a refresh the count lags by one
        // cycle (follow shows 0, unfollow shows 1).
        $this->persona->refresh();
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
        if (Auth::id() === null) {
            return;
        }

        $track = Track::find($trackId);
        if ($track === null) {
            return;
        }

        // Self-reposts are blocked by the action; this guard
        // compares against the ACTIVE persona, which is the
        // identity the repost would belong to.
        $acting = ActingPersona::current();

        if ($acting !== null && (int) $track->persona_id === (int) $acting->id) {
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
        if (Auth::id() === null) {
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
    // Edit profile modal (managers with the profile permission only)
    // -----------------------------------------------------------------
    //
    // The persona's managers edit the PUBLIC identity here:
    // display name, link (slug), type, bio, location,
    // avatar and banner. The account's own settings
    // (email, password) are untouched -- they live on the
    // settings page and are not public.
    //
    // The same `UpdatePersona` action is used as the
    // persona management page so the validation shape
    // and side-effects (file storage, deletion of the
    // old file, ...) stay in one place.
    //
    // State mirrors the input shape: name, slug and
    // location are strings, avatar + banner are nullable
    // `WithFileUploads` slots, and `removeBanner` is the
    // boolean flag for the "Remove current banner"
    // checkbox.

    public bool $showEditProfileModal = false;

    public string $editName = '';

    public string $editSlug = '';

    public string $editType = 'artist';

    public string $editBio = '';

    public string $editLocation = '';

    public mixed $editAvatar = null;

    public mixed $editBanner = null;

    public bool $removeBanner = false;

    /**
     * Open the edit profile modal and pre-fill the
     * form with the persona's current values.
     * Restricted to managers whose role may edit the
     * public profile; anybody else hitting this
     * method (e.g. via a hand-crafted Livewire
     * call) gets a no-op.
     */
    public function openEditProfileModal(): void
    {
        if (! $this->canEditProfile()) {
            return;
        }

        $this->editName = $this->persona->name;
        $this->editSlug = $this->persona->slug;
        $this->editType = $this->persona->type->value;
        $this->editBio = (string) $this->persona->bio;
        $this->editLocation = (string) $this->persona->location;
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
        $this->editSlug = '';
        $this->editType = 'artist';
        $this->editBio = '';
        $this->editLocation = '';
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
            'editSlug' => ['required', 'string', 'min:1', 'max:120', 'alpha_dash'],
            'editType' => ['required', 'string', 'in:'.implode(',', array_column(PersonaType::cases(), 'value'))],
            'editBio' => ['nullable', 'string', 'max:2000'],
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
        if (! $this->canEditProfile()) {
            return;
        }

        $validated = $this->validate($this->profileEditRules());

        try {
            (new UpdatePersona)->update($this->persona, [
                'name' => $validated['editName'],
                'slug' => $validated['editSlug'],
                'type' => $validated['editType'],
                'bio' => $validated['editBio'] ?? null,
                'location' => $validated['editLocation'] ?? null,
                'avatar' => $validated['editAvatar'] ?? null,
                'banner' => $validated['editBanner'] ?? null,
                'removeBanner' => (bool) ($validated['removeBanner'] ?? false),
            ]);
        } catch (ValidationException $exception) {
            // A taken slug arrives with the action's own key; move
            // it onto the form's field so the user actually sees it.
            throw ValidationException::withMessages([
                'editSlug' => $exception->validator->errors()->first(),
            ]);
        }

        // Refresh so the page's header (name, bio, location,
        // avatar, banner) reflects the new values
        // without a full page reload.
        $this->persona->refresh();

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
        if (! $this->canManageContent()) {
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
        if (! $this->canManageContent()) {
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
            ], $this->persona);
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
     *
     * An ALBUM holds the OWNER persona's tracks only (it is a
     * release, not a curation), so a track that belongs to another
     * persona is refused -- the check is on the server, because the
     * picked ids are untrusted input.
     */
    public function addPlaylistTrack(int $trackId): void
    {
        if (! $this->canManageContent()) {
            return;
        }

        $track = Track::query()->where('is_public', true)->find($trackId);

        if ($track === null) {
            return;
        }

        if ($this->creatingAlbum && (int) $track->persona_id !== (int) $this->persona->id) {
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
        if (! $this->canManageContent()) {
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
        if (! $this->canManageContent()) {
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
            'persona' => $this->persona->slug,
            'playlist' => $slug,
        ]);
    }

    /**
     * The public tracks the picker offers. The tracks that are
     * already picked are left out.
     *
     * An ALBUM is a release by one persona, so its tracks have to
     * belong to that persona -- the picker only suggests the
     * profile's own tracks. A PLAYLIST is a curation and may hold
     * anybody's public track, so there every public track is
     * offered.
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

        $tracks = Track::query()
            ->where('is_public', true)
            ->where('title', 'like', '%'.$query.'%')
            ->whereNotIn('id', $this->playlistTrackIds)
            ->with('persona:id,name,slug,avatar_path')
            ->orderByDesc('created_at');

        if ($this->creatingAlbum) {
            $tracks->where('persona_id', $this->persona->id);
        }

        return $tracks->limit(10)->get();
    }

    /**
     * The tracks the owner picked, in order.
     *
     * The picked ids are untrusted input (a public property), so
     * the list is read back from the database -- and for an ALBUM
     * only the owner persona's tracks survive the filter, which is
     * what ends up in the album.
     *
     * @return Collection<int, Track>
     */
    #[Computed]
    public function playlistPickedTracks(): Collection
    {
        if ($this->playlistTrackIds === []) {
            return new Collection;
        }

        $query = Track::query()
            ->where('is_public', true)
            ->whereIn('id', $this->playlistTrackIds)
            ->with('persona:id,name,slug,avatar_path');

        if ($this->creatingAlbum) {
            $query->where('persona_id', $this->persona->id);
        }

        $tracks = $query->get()->keyBy('id');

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
    #[Locked]
    public ?int $editingEventId = null;

    public string $eventTitle = '';

    public string $eventVenue = '';

    public string $eventCity = '';

    public string $eventCountry = '';

    public string $eventStartsAt = '';

    public string $eventEndsAt = '';

    public string $eventDescription = '';

    public string $eventTicketUrl = '';

    /**
     * The extra links of the event (the tickets have their own
     * field).
     *
     * A public property, so it is untrusted input: the action
     * cleans every row again before it is written.
     *
     * @var array<int, array{label: string, url: string}>
     */
    public array $eventLinks = [];

    public bool $eventIsPublic = true;

    /**
     * Open the "Add event" modal. Owner-only: a non-owner
     * hitting this method (e.g. via a hand-crafted Livewire
     * call) is a no-op.
     */
    public function openEventModal(): void
    {
        if (! $this->canManageContent()) {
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
        if (! $this->canManageContent()) {
            return;
        }

        $event = Event::query()
            ->where('persona_id', $this->persona->id)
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
        $this->eventLinks = $event->extraLinkRows();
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
     * Add a link row to the modal.
     *
     * The "+" button next to the links: an event often has more
     * than one address (the tickets, the venue, the band's page).
     * Owner-only, and it never grows past `Event::MAX_LINKS`.
     */
    public function addEventLink(): void
    {
        if (! $this->canManageContent()) {
            return;
        }

        if (count($this->eventLinks) >= Event::MAX_LINKS) {
            return;
        }

        $this->eventLinks[] = ['label' => '', 'url' => ''];
    }

    /**
     * Remove a link row from the modal.
     *
     * The index comes from the browser, so it is checked against
     * the current list before anything is removed.
     */
    public function removeEventLink(int $index): void
    {
        if (! $this->canManageContent()) {
            return;
        }

        if (! array_key_exists($index, $this->eventLinks)) {
            return;
        }

        unset($this->eventLinks[$index]);

        // The list is a list again (the keys were the indexes).
        $this->eventLinks = array_values($this->eventLinks);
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
        if (! $this->canManageContent()) {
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
            'links' => $validated['eventLinks'] ?? [],
            'is_public' => (bool) ($validated['eventIsPublic'] ?? true),
        ];

        if ($this->editingEventId !== null) {
            $event = Event::query()
                ->where('persona_id', $this->persona->id)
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

        (new CreateEvent)->create($payload, $this->persona);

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
            // The extra links: a list of label + url rows the
            // artist added with the "+" button. The rules are
            // per row, so a broken row points at itself.
            'eventLinks' => ['array', 'max:'.Event::MAX_LINKS],
            'eventLinks.*.label' => ['nullable', 'string', 'max:60'],
            'eventLinks.*.url' => ['nullable', 'string', 'url:http,https', 'max:2048'],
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
        $this->eventLinks = [];
        $this->eventIsPublic = true;
    }

    /**
     * Does the signed-in user manage this persona (any role)?
     *
     * The rule lives in the policy (`PersonaPolicy::activate` -- the
     * same "may this account act for this persona" question).
     */
    private function isManager(): bool
    {
        $user = Auth::user();

        if ($user === null) {
            return false;
        }

        return Gate::forUser($user)->allows('activate', $this->persona);
    }

    /**
     * May the signed-in user edit this persona's PUBLIC profile from
     * the inline editor on this page?
     *
     * The rule lives in the policy (`PersonaPolicy::editProfile`):
     * the role on the persona. The MANAGE page (the full identity
     * editor) asks for the `manage-personas` permission as well --
     * see `PersonaPolicy::update`.
     */
    private function canEditProfile(): bool
    {
        $user = Auth::user();

        if ($user === null) {
            return false;
        }

        return Gate::forUser($user)->allows('editProfile', $this->persona);
    }

    /**
     * A new search term resets the page (a filter that changes
     * the RESULT SET must not land on page 7 of the old one), and
     * typing on a tab that does not list the persona's own tracks
     * takes the visitor to the Tracks tab -- the box is in the
     * header, on every tab, so it must never sit there doing
     * nothing. CLEARING the box leaves the visitor where they
     * are: they were browsing that tab on purpose.
     */
    public function updatedTrackSearch(): void
    {
        $this->resetPage();

        if ($this->searchTerm() !== '' && ! in_array($this->activeTab, self::TRACK_TABS, true)) {
            $this->redirectRoute('persona.show', [
                'persona' => $this->persona,
                'tab' => 'tracks',
                'q' => $this->searchTerm(),
            ], navigate: true);
        }
    }

    /**
     * The trimmed search term (an empty string when the box only
     * holds whitespace).
     */
    private function searchTerm(): string
    {
        return trim($this->trackSearch);
    }

    /**
     * The LIKE pattern the track tabs filter on. Empty when the
     * search is inactive.
     */
    private function searchLike(): ?string
    {
        $term = $this->searchTerm();

        return $term === '' ? null : "%{$term}%";
    }

    /**
     * May the signed-in user publish content for this persona?
     *
     * The rule lives in the policy (`PersonaPolicy::publish`): the
     * account's role on the persona has to allow content management.
     */
    private function canManageContent(): bool
    {
        $user = Auth::user();

        if ($user === null) {
            return false;
        }

        return Gate::forUser($user)->allows('publish', $this->persona);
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
        $acting = ActingPersona::current();
        if ($acting === null) {
            return null;
        }

        return array_values(Like::query()
            ->where('persona_id', $acting->id)
            ->pluck('track_id')
            ->map(fn ($id): int => (int) $id)
            ->all());
    }

    /**
     * The counts the About modal carries (the
     * "...more" control in the header opens it).
     *
     * Only PUBLIC content counts: a visitor opens
     * the modal, and a draft playlist, a private
     * event or an unpublished service is not theirs
     * to know about. Zero counts are left out of the
     * modal by the view -- a number that tells the
     * visitor nothing just clutters the list.
     *
     * @return array{albums: int, playlists: int, services: int, events: int}
     */
    #[Computed]
    public function aboutCounts(): array
    {
        return [
            'albums' => Playlist::query()
                ->where('persona_id', $this->persona->id)
                ->albums()
                ->where('is_public', true)
                ->count(),
            'playlists' => Playlist::query()
                ->where('persona_id', $this->persona->id)
                ->playlists()
                ->where('is_public', true)
                ->count(),
            'services' => $this->persona->services()
                ->where('is_public', true)
                ->count(),
            'events' => $this->persona->events()
                ->where('is_public', true)
                ->upcoming()
                ->count(),
        ];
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
        $acting = ActingPersona::current();
        if ($acting === null) {
            return null;
        }

        return array_values(Repost::query()
            ->where('persona_id', $acting->id)
            ->pluck('track_id')
            ->map(fn ($id): int => (int) $id)
            ->all());
    }

    public function render(): View
    {
        $acting = ActingPersona::current();

        // The SEO metadata. The plain profile pages describe the
        // PERSONA; a service page describes the SERVICE (the
        // canonical url is the service's own).
        app(SeoContext::class)->set($this->service !== null
            ? Seo::forService($this->service)
            : Seo::forPersona($this->persona));

        return view('livewire.profiles.show', [
            'tabs' => $this->visibleTabs,
            'isManager' => $this->isManager(),
            'canEditProfile' => $this->canEditProfile(),
            'canManageContent' => $this->canManageContent(),
            'aboutCounts' => $this->aboutCounts,
            'actingPersona' => $acting,
            'isFollowing' => $acting !== null
                && (int) $acting->id !== (int) $this->persona->id
                && $this->persona->followers()
                    ->where('follower_persona_id', $acting->id)
                    ->exists(),
        ]);
    }
}
