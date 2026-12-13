<?php

declare(strict_types=1);

namespace App\Livewire\Player;

use App\Livewire\Actions\CreatePlaylist;
use App\Livewire\Actions\ManagePlaylistTracks;
use App\Livewire\Actions\RecordListen;
use App\Livewire\Actions\ToggleFollow;
use App\Livewire\Actions\ToggleTrackLike;
use App\Models\Follow;
use App\Models\Like;
use App\Models\Playlist;
use App\Models\Track;
use App\Player\PlayQueue;
use App\Support\ActingPersona;
use App\Support\AudioToken;
use App\Support\AudioUrl;
use App\Support\Throttle;
use App\Support\TrackUrl;
use App\Support\Turnstile;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Renderless;
use Livewire\Component;

/**
 * Persistent audio player shown at the bottom of every page that uses
 * the `layouts.app` or `layouts.landing` layout.
 *
 * The actual WaveSurfer.js instance is created and torn down by Alpine
 * on the client; this component is the data layer — it provides the
 * URLs (audio stream + waveform peaks), a single Livewire action
 * (`loadTrack`) that a page can dispatch to start playback, and the
 * "now playing" queue that backs the global player.
 *
 * Playback state (currentTrackId, position) lives in localStorage so
 * the audio survives page navigation without a server roundtrip. The
 * queue itself is DB-backed (one row per user-track, ordered by
 * position) so it survives hard refreshes and is per-user across
 * devices.
 */
class GlobalPlayer extends Component
{
    /**
     * How many direct URLs the batch lookup (`audioFileUrls`) will
     * answer in one request. The player asks for the whole page at
     * once (the cards' `data-track-id` markers + the queue); a feed
     * holds dozens of cards, and an unbounded "give me every id"
     * would let a crafted request walk the catalogue in one call.
     */
    public const DIRECT_URL_BATCH_LIMIT = 200;

    /**
     * Whether the queue panel is currently open. Bound to a
     * `<flux:modal wire:model="showQueue">` so the modal opens
     * and closes with this flag.
     */
    public bool $showQueue = false;

    /**
     * The user's play queue, ordered by position. Each entry has
     * the track fields Alpine needs to render the queue panel
     * (no audio_url — the panel doesn't play, only the bar does).
     *
     * @var list<array{
     *     id: int,
     *     queue_item_id: int,
     *     slug: string,
     *     title: string,
     *     artist: string,
     *     cover_image_path: ?string,
     *     cover_url: ?string,
     *     duration_ms: ?int,
     *     is_public: bool,
     *     stream_key: ?string,
     *     audio_file_url: ?string,
     *     url: string,
     * }>
     */
    public array $queue = [];

    /**
     * Whether the "save the queue as a playlist" form is open
     * inside the queue panel.
     */
    public bool $showSavePlaylistForm = false;

    /**
     * The title of the playlist that is about to be created from
     * the queue.
     */
    public string $playlistTitle = '';

    /**
     * Whether the playlist created from the queue is public.
     *
     * Defaults to false: a queue can contain the owner's PRIVATE
     * tracks, and a public playlist would leak their title and
     * cover to everyone (the playlist page renders the track
     * cards of every track it holds).
     */
    public bool $playlistIsPublic = false;

    /**
     * The audio stream URL of the given track -- the MINT FALLBACK.
     *
     * The player builds `/audio/<stream key>` client side from the
     * payload (that is what makes play start without a round trip);
     * this method is only called when a payload carries no key (a
     * stale cached card, a restored session) or on the error-retry
     * path. Kept as a Livewire method (not a computed property) so it
     * can be invoked directly from Alpine:
     * `$wire.call('audioUrl', trackId)`.
     *
     * The returned URL is addressed by the track's opaque `stream_key`
     * and path-relative so the browser resolves it against the current
     * page's origin -- a mismatched `APP_URL` (localhost vs 127.0.0.1)
     * cannot turn the audio into a cross-origin request.
     *
     * It is also the GATE CHECKPOINT for the human check
     * (docs/TURNSTILE.md): an UNVERIFIED guest is told nothing -- the
     * null makes the client ask `turnstileGateRequired()`, which is
     * what distinguishes "the gate" from "the track is not visible".
     * A signed-in account and a verified session pass straight
     * through. (In the normal flow the client never gets here: the
     * gate is checked BEFORE the URL is built, from the server-rendered
     * `data-audio-gate` marker.)
     */
    public function audioUrl(int $trackId): ?string
    {
        // The human check (docs/TURNSTILE.md): an UNVERIFIED guest is
        // told nothing -- the null makes the client ask
        // `turnstileGateRequired()`, which is what distinguishes
        // "the gate" from "the track is not visible". A signed-in
        // account and a verified session pass straight through.
        if (Turnstile::gated()) {
            return null;
        }

        $track = $this->visibleTrack($trackId);

        if ($track === null) {
            return null;
        }

        return AudioUrl::stream($track);
    }

    /**
     * Whether the CURRENT visitor owes the human check before any
     * audio URL is minted to them.
     *
     * The client asks this when a mint returned null, because a null
     * is ambiguous (the track may simply be invisible to the caller).
     * Only the gate answers "put the widget up".
     */
    public function turnstileGateRequired(): bool
    {
        return Turnstile::gated();
    }

    /**
     * The browser solved the challenge and hands the token over.
     *
     * The token is UNTRUSTED input -- it is the string the widget's
     * callback produced, or anything a hostile client typed -- and
     * Cloudflare's siteverify is the judge. The verdict is stored as
     * the session flag (`Turnstile::markSessionPassed()`), which is
     * what every later mint reads; the single-use token is never
     * verified twice.
     */
    public function verifyHuman(mixed $token): bool
    {
        if (! Turnstile::enabled()) {
            return true;
        }

        if (! Turnstile::verifyToken($token, request()->ip())) {
            return false;
        }

        Turnstile::markSessionPassed();

        // The verified guest now earns the SAME direct-delivery cookie
        // a signed-in account gets from the middleware: nginx serves
        // the bytes from here on, without a PHP round trip. Without
        // the secret configured this is a no-op (`AudioToken::mint`
        // refuses) and the player keeps using the PHP stream route.
        AudioToken::mint();

        return true;
    }

    /**
     * Mint the DOWNLOAD url for the track card's download item.
     *
     * The card used to render the href into the page, where a
     * scraper could harvest signed URLs for the whole feed without
     * ever clicking -- so the download is now click-minted: the card
     * dispatches `track-download-request`, the player mints here,
     * and the gate applies exactly as it does for playback.
     *
     * The downloadability rule is the controller's (`canDownload`):
     * the track's managers always may; everybody else only when the
     * artist flagged the track downloadable.
     */
    public function mintDownload(int $trackId): ?string
    {
        if (Turnstile::gated()) {
            return null;
        }

        $track = $this->visibleTrack($trackId);

        if ($track === null) {
            return null;
        }

        $viewer = Auth::user();

        if (! $track->is_downloadable && ! ($viewer !== null && $track->persona->isManagedBy($viewer))) {
            return null;
        }

        return AudioUrl::download($track);
    }

    /**
     * The DIRECT nginx URL (`/audiofile/...`) of a track's audio, or
     * null when this visitor cannot use it.
     *
     * WHY THE PLAYER ASKS: a guest's payloads are rendered BEFORE
     * they pass the human check, and `AudioToken::availableToVisitor()`
     * withholds the direct URL from an unverified guest -- so every
     * `audio_file_url` on the page is null at that moment. Passing
     * the gate mints the cookie (`verifyHuman()`), but the payloads
     * already sitting in the DOM stay stale, and the player would
     * keep streaming through the PHP route for the rest of the page's
     * life. This method is the upgrade path: the player asks for the
     * current track's direct URL (once per track, cached) and switches
     * to nginx's delivery without a reload.
     *
     * It answers null for the same reasons the model does: no
     * secure_link location on this deployment, a legacy file outside
     * the stream-key layout, a track the caller may not see, or a
     * visitor who still cannot hold the cookie. The player then keeps
     * the PHP stream route, which always works.
     */
    public function audioFileUrl(int $trackId): ?string
    {
        $track = $this->visibleTrack($trackId);

        if ($track === null) {
            return null;
        }

        return $track->audioFileUrl();
    }

    /**
     * The DIRECT nginx URLs for a WHOLE PAGE of tracks, in ONE round
     * trip.
     *
     * This is the batch behind the player's prefetch. A guest who has
     * just passed the human check sits on a page whose payloads were
     * rendered BEFORE they were eligible (`audio_file_url: null`),
     * and asking per click would spend a lookup on every first play.
     * The player collects the page's track ids (the cards'
     * `data-track-id` markers + the queue) and asks ONCE instead; the
     * answer warms the client-side cache, so every later play click
     * on this page goes straight to the nginx delivery with zero
     * round trips. The single lookup (`audioFileUrl()`) stays as the
     * fallback for tracks that appear or become visible later.
     *
     * The ids are untrusted browser input: they are deduped, capped,
     * and every track goes through the SAME visibility rule as the
     * single lookup (`visibleTracks()` -> `TrackPolicy::view`). A
     * track the visitor cannot see -- or one without a direct URL --
     * is left OUT of the map entirely: an absent key tells the client
     * nothing, while a cached null would needlessly pin "no direct
     * url" on a track that may become eligible a moment later.
     *
     * The keys are INT ids -- PHP converts numeric-string keys to
     * int, so `array<int, string>` is the truthful type. json_encode
     * emits them as JSON-object string keys ("42": "..."), which is
     * what the player's `Object.keys()` reads.
     *
     * Renderless on purpose: a URL lookup must not re-render the
     * player component in the middle of a playback.
     *
     * @param  list<int|string>  $trackIds
     * @return array<int, string>
     */
    #[Renderless]
    public function audioFileUrls(array $trackIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $trackIds)));

        if ($ids === []) {
            return [];
        }

        $ids = array_slice($ids, 0, self::DIRECT_URL_BATCH_LIMIT);

        $urls = [];

        foreach ($this->visibleTracks($ids) as $trackId => $track) {
            $url = $track->audioFileUrl();

            if (is_string($url) && $url !== '') {
                $urls[$trackId] = $url;
            }
        }

        return $urls;
    }

    /**
     * Mint a fresh `audio_token` cookie NOW -- the player asks for
     * this in TWO places: when a direct fetch FAILED (the only moment
     * the CLIENT can detect an expiry -- the cookie is httpOnly, so
     * the browser cannot read its own expiry), and when the TAB
     * REGAINS VISIBILITY (a backgrounded tab can sleep past the TTL
     * while the listener is away, and renewing it there means the
     * next play does not 403 at nginx first). The trigger is
     * per-browser TIME rather than a server EVENT, so neither a
     * broadcast nor a proactive timer is used. Once the fresh cookie
     * has landed, the direct URLs already sitting in the page's
     * payloads work again on the next load -- the URL never embeds
     * the token, only the cookie carries it.
     *
     * The checks mirror the minting rules everywhere else: the
     * feature must be on, the visitor must be someone the cookie is
     * minted for at all (a signed-in account or a Turnstile-verified
     * guest -- availableToVisitor()), and `needsMint()` keeps a
     * still-valid cookie from being churned. Anything else is a
     * silent no-op.
     */
    public function refreshAudioToken(): void
    {
        if (AudioToken::enabled()
            && AudioToken::availableToVisitor()
            && AudioToken::needsMint()) {
            AudioToken::mint();
        }
    }

    /**
     * URL of the waveform peaks JSON for the given track.
     *
     * The peaks live on the PRIVATE `tracks` disk, so they are
     * streamed through `AudioStreamController::peaks()` (which
     * applies the same visibility rule as the audio: public tracks
     * for anybody, private tracks only for their owner). The URL
     * is path-relative for the same reason `audioUrl()` is.
     */
    public function peaksUrl(int $trackId): ?string
    {
        $track = $this->visibleTrack($trackId);

        if ($track === null || $track->waveform_path === null) {
            return null;
        }

        return parse_url(
            route('audio.peaks', ['track' => $track->slug]),
            PHP_URL_PATH,
        ) ?: null;
    }

    /**
     * Whether the signed-in user likes the track, and how many
     * likes it has.
     *
     * The global player's heart button needs it: the icon swaps
     * between the filled and the outline heart. The state comes
     * from the server (one indexed query) instead of from the
     * `track-selected` payload -- there are many producers of
     * that payload, and a missed one would silently show a wrong
     * heart.
     *
     * @return array{liked: bool, count: int}
     */
    public function likeState(int $trackId): array
    {
        $track = $this->visibleTrack($trackId);

        if ($track === null) {
            return ['liked' => false, 'count' => 0];
        }

        $actingPersonaId = ActingPersona::id();

        return [
            'liked' => $actingPersonaId !== null
                && Like::query()
                    ->where('persona_id', $actingPersonaId)
                    ->where('track_id', $track->id)
                    ->exists(),
            'count' => (int) $track->likes_count,
        ];
    }

    /**
     * Toggle the signed-in user's like on a track.
     *
     * Returns the new state so the player can update its icon
     * without a second round trip.
     *
     * @return array{liked: bool, count: int}
     */
    public function toggleLike(int $trackId): array
    {
        $track = $this->visibleTrack($trackId);

        if ($track === null) {
            return ['liked' => false, 'count' => 0];
        }

        $user = Auth::user();

        if ($user === null || ! Gate::forUser($user)->allows('like', $track)) {
            return $this->likeState($trackId);
        }

        (new ToggleTrackLike)->toggle($track);

        return $this->likeState($trackId);
    }

    /**
     * Lightweight track summary Alpine reads on load (id, slug, title,
     * artist name, duration_ms, cover_url). Returns null if the track
     * is gone.
     *
     * @return array{id:int,slug:string,title:string,artist:string,duration_ms:?int,cover_url:?string,liked:bool,likes_count:int,stream_key:?string,audio_file_url:?string,is_public:bool}|null
     */
    public function trackSummary(int $trackId): ?array
    {
        $track = $this->visibleTrack($trackId);

        if ($track === null) {
            return null;
        }

        $like = $this->likeState($trackId);

        return [
            'id' => $track->id,
            'slug' => $track->slug,
            'title' => $track->title,
            'artist' => $track->persona->name,
            'duration_ms' => $track->duration_ms,
            // The player's heart button.
            'liked' => $like['liked'],
            'likes_count' => $like['count'],
            // The opaque stream address -- the player builds the
            // audio URL client side (no mint round trip).
            'stream_key' => $track->stream_key,
            // The DIRECT nginx URL (see `App\Support\AudioToken`),
            // null when this deployment has no secure_link location.
            'audio_file_url' => $track->audioFileUrl(),
            'is_public' => (bool) $track->is_public,
            // The queue panel renders the cover of the
            // currently playing track from this summary,
            // so the URL is built here (path-relative, like
            // every other image in the app) instead of
            // being assembled in JavaScript.
            // The thumbnail (a 512px derivative -- the player bar
            // renders this at ~48px). Falls back to the full cover
            // for tracks without a thumb.
            'cover_url' => $track->coverThumbUrl(),
        ];
    }

    /**
     * The URL of the TRACK PAGE of the track that is playing, so
     * the title in the bar can link to it.
     *
     * The URL comes from the SERVER, for the same reason as the
     * heart's state: the `track-selected` event has many
     * producers and not every one of them carries a URL (and a
     * URL that is built by hand goes stale the moment the artist
     * renames their track or their persona).
     *
     * Null when the track is not visible to the viewer (a private
     * track of somebody else) -- the title then renders as plain
     * text instead of a broken link.
     */
    public function trackUrl(int $trackId): ?string
    {
        $track = $this->visibleTrack($trackId);

        if ($track === null) {
            return null;
        }

        return app(TrackUrl::class)->for($track->id);
    }

    /**
     * Format a duration in milliseconds as `m:ss` (or `h:mm:ss` for
     * anything over an hour).
     *
     * Used for the per-track duration in the queue panel and for
     * the total length of the queue. Unknown durations render as
     * `--:--` so the column stays aligned.
     */
    public function durationLabel(?int $milliseconds): string
    {
        if ($milliseconds === null || $milliseconds <= 0) {
            return '--:--';
        }

        $totalSeconds = (int) round($milliseconds / 1000);
        $hours = intdiv($totalSeconds, 3600);
        $minutes = intdiv($totalSeconds % 3600, 60);
        $seconds = $totalSeconds % 60;

        if ($hours > 0) {
            return sprintf('%d:%02d:%02d', $hours, $minutes, $seconds);
        }

        return sprintf('%d:%02d', $minutes, $seconds);
    }

    /**
     * The total length of the queue as a human-readable label
     * ("12 min", "1 hr 5 min").
     */
    public function queueDurationLabel(): string
    {
        $total = 0;

        foreach ($this->queue as $item) {
            $total += (int) ($item['duration_ms'] ?? 0);
        }

        if ($total <= 0) {
            return '';
        }

        $minutes = (int) round($total / 60000);

        if ($minutes < 1) {
            return __('less than a minute');
        }

        if ($minutes < 60) {
            return trans_choice('{1} :count minute|[2,*] :count minutes', $minutes, ['count' => $minutes]);
        }

        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return $rest === 0
            ? trans_choice('{1} :count hour|[2,*] :count hours', $hours, ['count' => $hours])
            : sprintf('%s %s', trans_choice('{1} :count hour|[2,*] :count hours', $hours, ['count' => $hours]), trans_choice('{1} :count minute|[2,*] :count minutes', $rest, ['count' => $rest]));
    }

    /**
     * The state of the follow on the ARTIST of the given track (the
     * uploader), as the signed-in user sees it.
     *
     * The player bar carries a "Follow" button for the artist of
     * the track that is playing. The state comes from the SERVER
     * (one call per track change) for the same reason the heart's
     * state does: the `track-selected` event has many producers and
     * a producer that forgets to carry the flag would show a wrong
     * button.
     *
     * @return array{artist_id: int, following: bool, followers_count: int, is_self: bool}
     */
    public function artistState(int $trackId): array
    {
        $track = $this->visibleTrack($trackId);

        if ($track === null) {
            return [
                'artist_id' => 0,
                'following' => false,
                'followers_count' => 0,
                'is_self' => false,
            ];
        }

        $actingPersonaId = ActingPersona::id();
        $artistId = (int) $track->persona_id;

        return [
            'artist_id' => $artistId,
            'following' => $actingPersonaId !== null
                && Follow::query()
                    ->where('follower_persona_id', $actingPersonaId)
                    ->where('followed_persona_id', $artistId)
                    ->exists(),
            'followers_count' => (int) $track->persona->followers_count,
            // The active persona cannot follow itself, so the
            // button is hidden for one's own track.
            'is_self' => $actingPersonaId !== null && $actingPersonaId === $artistId,
        ];
    }

    /**
     * Toggle the signed-in user's follow on the artist of the given
     * track. Returns the new state so the button updates without a
     * second round trip.
     *
     * @return array{artist_id: int, following: bool, followers_count: int, is_self: bool}
     */
    public function toggleArtistFollow(int $trackId): array
    {
        $track = $this->visibleTrack($trackId);

        if ($track === null) {
            return $this->artistState($trackId);
        }

        $user = Auth::user();

        // A blocked persona cannot gain new followers, and nobody
        // follows themselves -- both rules live in the policy
        // (`PersonaPolicy::follow`).
        if ($user === null || ! Gate::forUser($user)->allows('follow', $track->persona)) {
            return $this->artistState($trackId);
        }

        // The action is a no-op for a guest and for oneself.
        (new ToggleFollow)->toggle($track->persona);

        return $this->artistState($trackId);
    }

    /**
     * Record a listen for the current track. Called by the Alpine
     * global player once the listener has been LISTENING for the
     * threshold (30 s), or when the track ends -- whichever comes
     * first. Returns the track's play count as the server now holds
     * it, so the card that is on screen can show the new number
     * without a reload. The RecordListen action handles dedupe.
     */
    public function recordPlay(int $trackId): int
    {
        // The scope is dropped: the owner may listen to their own
        // track before the waveform is ready.
        $track = Track::withoutGlobalScope('processed')->withoutGlobalScope('persona_not_blocked')->find($trackId);

        if ($track === null) {
            return 0;
        }

        // The counter only moves for a track that can be heard
        // (`TrackPolicy::listen`) -- otherwise a hand-crafted call
        // would inflate the number of a private track.
        if (! Gate::allows('listen', $track)) {
            return 0;
        }

        app(RecordListen::class)->record($track, request());

        return (int) $track->fresh()->plays_count;
    }

    /**
     * Hydrate the queue on mount. A signed-in user's queue lives in
     * the database, a guest's in the session -- the service picks
     * the right backend.
     */
    public function mount(): void
    {
        $this->refreshQueue();
    }

    /**
     * The queue service. It picks the backend: the database for a
     * signed-in user, the session for a guest.
     */
    private function playQueue(): PlayQueue
    {
        return app(PlayQueue::class);
    }

    /**
     * Reload the queue. Called after any mutation
     * (add/remove/reorder) so the panel re-renders with the
     * new state.
     */
    public function refreshQueue(): void
    {
        $queue = $this->playQueue();

        // A signed-in user's queue lives in the database. Whatever
        // they had queued as a guest is a leftover -- drop it, so it
        // cannot come back when they sign out again.
        if (! $queue->isGuest()) {
            $queue->forgetSessionQueue();
        }

        $this->queue = $queue->rows();
    }

    /**
     * Append a track to the queue. Idempotent on the action layer
     * (re-adding is a no-op).
     *
     * Guests are supported: their queue lives in the session (see
     * `App\Player\PlayQueue`).
     */
    public function addToQueue(int $trackId): void
    {
        $track = $this->visibleTrack($trackId);

        if ($track === null) {
            return;
        }

        $this->playQueue()->add((int) $track->id);
        $this->refreshQueue();
    }

    /**
     * Replace the entire queue with the given list of track IDs,
     * in order.
     *
     * Any tracks in the old queue that the caller didn't pass in
     * are gone (the caller is the source of truth for "what's in
     * the queue now").
     *
     * Used by `playTrackInQueue()` -- playing a track re-orders
     * the queue, it never empties it.
     *
     * @param  list<int>  $trackIds
     */
    public function replaceQueue(array $trackIds): void
    {
        $ids = array_values(array_unique(array_map('intval', $trackIds)));
        $visible = $this->visibleTracks($ids);

        // Preserve the caller's order rather than the natural DB
        // order — if the caller says [3, 1, 2], the queue should
        // be 3, 1, 2.
        $orderedIds = array_values(array_filter(
            $ids,
            fn (int $id): bool => isset($visible[$id]),
        ));

        $this->playQueue()->replace($orderedIds);

        $this->refreshQueue();
    }

    /**
     * Append a list of tracks to the queue.
     *
     * Used by the playlist page's "Add to play queue" button: every
     * track of the playlist joins the queue, in the playlist's
     * order, at the END of the queue (the existing "now playing /
     * up next" order is preserved).
     *
     * Tracks that are already queued are skipped (the queue is
     * idempotent), so the button is safe to click twice.
     *
     * @param  list<int>  $trackIds
     */
    public function addTracksToQueue(array $trackIds): void
    {
        $ids = array_values(array_unique(array_map('intval', $trackIds)));
        $visible = $this->visibleTracks($ids);

        foreach ($ids as $trackId) {
            if (! isset($visible[$trackId])) {
                continue;
            }

            $this->playQueue()->add($trackId);
        }

        $this->refreshQueue();
    }

    /**
     * REPLACE the queue with the given tracks and start playing
     * the first one.
     *
     * The playlist page's "Add to play queue" button asks first
     * (`Replace the queue` / `Add to the end`): this is the
     * "replace" answer. Everything that was queued is gone, the
     * playlist's tracks become the whole queue in the playlist's
     * order, and playback starts on the FIRST track.
     *
     * The tracks the viewer may not see are dropped (the same
     * visibility rule as every other queue path), and an empty
     * result is a silent no-op -- there is nothing to replace the
     * queue with, and the user's queue must survive a playlist
     * they cannot hear.
     *
     * Guests are supported: their queue lives in the session.
     *
     * @param  list<int>  $trackIds
     */
    public function playTracksAsQueue(array $trackIds): void
    {
        $ids = array_values(array_unique(array_map('intval', $trackIds)));
        $visible = $this->visibleTracks($ids);

        // The caller's order is the queue's order (not the natural
        // DB order) -- the playlist's tracklist is the point.
        $orderedIds = array_values(array_filter(
            $ids,
            fn (int $id): bool => isset($visible[$id]),
        ));

        if ($orderedIds === []) {
            return;
        }

        $this->playQueue()->replace($orderedIds);
        $this->refreshQueue();

        // Start playing the first track. `playFromQueue()` builds
        // the FULL `track-selected` payload (id, slug, title,
        // artist, duration, cover, stream key) and flags it with
        // `keepQueue: true`, so the Alpine player leaves the queue
        // we just wrote exactly as it is.
        $this->playFromQueue($orderedIds[0]);
    }

    /**
     * Open the "save the queue as a playlist" form inside the
     * queue panel. The title is pre-filled with something the
     * user can edit (or just accept).
     */
    public function openSavePlaylistForm(): void
    {
        if (! auth()->check() || $this->queue === []) {
            return;
        }

        $this->playlistTitle = __('Queue · :date', ['date' => now()->format('M j')]);
        $this->playlistIsPublic = false;
        $this->showSavePlaylistForm = true;
    }

    /**
     * Close the form without creating anything.
     */
    public function cancelSavePlaylist(): void
    {
        $this->showSavePlaylistForm = false;
        $this->playlistTitle = '';
    }

    /**
     * Create a playlist from the current queue.
     *
     * The tracks are added in queue order. The queue itself is
     * NOT touched -- saving it as a playlist leaves the queue
     * exactly as it was.
     *
     * The playlist is private unless the user explicitly ticks
     * the "public" box, and it stays private when the queue
     * holds a private track: the playlist page renders the track
     * cards of every track it holds, so a public playlist with a
     * private track in it would leak that track's title and
     * cover to everyone.
     */
    public function saveQueueAsPlaylist(): void
    {
        $user = auth()->user();

        if ($user === null || $this->queue === []) {
            $this->cancelSavePlaylist();

            return;
        }

        // Rate limit: 10 playlists an hour per user.
        Throttle::hit('playlists:'.(int) $user->id, 10, 3600);

        $title = trim($this->playlistTitle);

        // The playlist title is a public property, so it can be
        // anything the client sends -- validate it before it
        // reaches the database.
        $this->validate([
            'playlistTitle' => ['nullable', 'string', 'max:255'],
        ]);

        if ($title === '') {
            $title = __('Queue · :date', ['date' => now()->format('M j')]);
        }

        // Keep the queue's order.
        $trackIds = array_map(fn (array $item): int => (int) $item['id'], $this->queue);

        // The `processed` global scope is dropped: the queued tracks
        // were visible when they were queued, and the owner's own
        // track may still be waiting for its waveform.
        $tracks = Track::withoutGlobalScope('processed')->withoutGlobalScope('persona_not_blocked')
            ->whereIn('id', $trackIds)
            ->get()
            ->keyBy('id');

        $ordered = [];

        foreach ($trackIds as $trackId) {
            $track = $tracks->get($trackId);

            if ($track !== null) {
                $ordered[] = $track;
            }
        }

        $playlist = (new CreatePlaylist)->create([
            'title' => $title,
            'description' => null,
            'is_public' => $this->playlistIsPublic && ! $this->queueHasPrivateTracks(),
        ]);

        $added = (new ManagePlaylistTracks)->addMany($playlist, $ordered);

        $this->cancelSavePlaylist();

        Flux::toast(
            variant: 'success',
            text: __('Saved :count tracks to ":title".', [
                'count' => $added,
                'title' => $playlist->title,
            ]),
        );
    }

    /**
     * Whether the queue holds at least one private track.
     */
    public function queueHasPrivateTracks(): bool
    {
        foreach ($this->queue as $item) {
            if (! $item['is_public']) {
                return true;
            }
        }

        return false;
    }

    /**
     * Make the given track the "now playing" item of the queue
     * WITHOUT throwing the rest of the queue away.
     *
     * The played track becomes the first item and the tracks
     * that were already queued keep their relative order after
     * it. Playing a track must never empty the queue -- the user
     * builds a queue over time and expects it to survive.
     *
     * The queue is ordered "now playing, then up next", which is
     * why the played track goes first: the next / previous
     * buttons and the auto-advance on 'finish' all walk the
     * queue from the current track.
     */
    public function playTrackInQueue(int $trackId): void
    {
        $track = $this->visibleTrack($trackId);

        if ($track === null) {
            return;
        }

        $queued = $this->playQueue()->trackIds();

        // The track that is playing goes first, the rest keep
        // their order after it. Nothing is dropped, and a track
        // that is already queued is not duplicated.
        $ordered = array_values(array_unique(array_merge([(int) $track->id], $queued)));

        $this->replaceQueue($ordered);
    }

    /**
     * Remove a queue item by its id. Silently no-ops for items
     * the user doesn't own (the Livewire layer is the only
     * caller and we don't expose this to direct input).
     */
    public function removeFromQueue(int $queueItemId): void
    {
        $this->playQueue()->remove($queueItemId);
        $this->refreshQueue();
    }

    /**
     * Re-order the queue -- this is what the drag-and-drop in the
     * queue panel calls.
     *
     * The client sends the WHOLE list of queue item ids in their
     * new order. The ids are untrusted input: they are cast to
     * integers, and the action layer only ever touches the rows of
     * the current user (a guest's queue lives in their session).
     *
     * @param  array<int, mixed>  $order
     */
    public function reorderQueue(array $order): void
    {
        $ids = [];

        foreach ($order as $id) {
            if (is_numeric($id)) {
                $ids[] = (int) $id;
            }
        }

        if ($ids === []) {
            return;
        }

        $this->playQueue()->reorder($ids);
        $this->refreshQueue();
    }

    /**
     * Move a queue item up by one position. Bounded at the top.
     */
    public function moveQueueItemUp(int $queueItemId): void
    {
        $this->playQueue()->moveUp($queueItemId);
        $this->refreshQueue();
    }

    /**
     * Move a queue item down by one position. Bounded at the bottom.
     */
    public function moveQueueItemDown(int $queueItemId): void
    {
        $this->playQueue()->moveDown($queueItemId);
        $this->refreshQueue();
    }

    /**
     * Clear the entire queue. Wired to the "Clear" button in the
     * queue panel.
     */
    public function clearQueue(): void
    {
        $this->playQueue()->clear();
        $this->refreshQueue();
    }

    /**
     * Open the queue panel. Wired to a button in the global
     * player bar; closes via the modal's close button.
     */
    public function openQueue(): void
    {
        $this->showQueue = true;
    }

    /**
     * Open the queue panel AND dispatch a `track-selected`
     * event so the global player jumps to the clicked track
     * (and starts playing it). Called from the queue panel
     * when the user clicks a track in the list.
     *
     * The panel STAYS OPEN: picking a track is not "I'm done
     * here" -- the user usually wants to keep rearranging the
     * queue or pick another track. The "now playing" marker
     * moves to the row they clicked (the highlight is bound to
     * the player's Alpine state, so it follows along).
     *
     * The queue is NOT rebuilt here either: picking a track
     * out of the queue means "play this one", not "throw the
     * queue away and start over". The `keepQueue` flag tells
     * the Alpine player to leave the server-side queue alone
     * (the track cards, which DO re-order the queue, don't set
     * it).
     */
    public function playFromQueue(int $trackId): void
    {
        $item = collect($this->queue)->firstWhere('id', $trackId);

        if ($item === null) {
            return;
        }

        // The FULL track payload, not just the id: dispatching
        // only the id left the player bar without a title and
        // forced the audio URL through an extra server round
        // trip (the player needs the slug to build the stream
        // URL itself).
        $like = $this->likeState($trackId);

        $payload = [
            'id' => $trackId,
            'slug' => $item['slug'],
            'title' => $item['title'],
            'artist' => $item['artist'],
            'duration_ms' => $item['duration_ms'],
            'cover_url' => $item['cover_url'],
            // The opaque stream address -- the player builds the
            // URL client side (no mint round trip).
            'stream_key' => $item['stream_key'] ?? null,
            // The DIRECT nginx URL (see `App\Support\AudioToken`).
            'audio_file_url' => $item['audio_file_url'] ?? null,
            'is_public' => (bool) $item['is_public'],
            // The player's heart button.
            'liked' => $like['liked'],
            'likes_count' => $like['count'],
            'keepQueue' => true,
        ];

        $this->dispatch('track-selected', ...$payload);
    }

    /**
     * A track the caller is allowed to see.
     *
     * The global player is mounted in the PUBLIC layout, so its
     * methods are callable by an anonymous visitor. A private
     * track's title, slug, artist, duration and waveform must
     * not leak to somebody who is not the owner -- the same rule
     * the track page, the audio stream and the embed controller
     * apply (private tracks 404 for non-owners).
     *
     * Returns null when the track does not exist or is not
     * visible to the current user.
     */
    private function visibleTrack(int $trackId): ?Track
    {
        // The scopes are dropped: the owner may reach a PROCESSING
        // track (the upload redirects to its page) and a BLOCKED
        // persona's own track. The visibility predicate below (and
        // `isVisibleTo()` where the callers batch-check) decides
        // who actually gets the data.
        $track = Track::withoutGlobalScope('processed')
            ->withoutGlobalScope('persona_not_blocked')
            ->with('persona:id,name,slug,followers_count,blocked_at')
            ->find($trackId);

        if ($track === null) {
            return null;
        }

        $viewer = Auth::user();

        // The visibility rule lives in the policy
        // (`TrackPolicy::view`) -- the same rule the track page, the
        // audio stream and the embed apply (private tracks 404 for
        // non-owners).
        if (! Gate::forUser($viewer)->allows('view', $track)) {
            return null;
        }

        return $track;
    }

    /**
     * The tracks from the given ids that the current viewer may see,
     * keyed by id.
     *
     * ONE query for the whole batch -- the queue can hold dozens of
     * tracks (a playlist is added in one go), so checking them one
     * by one would be a query per track.
     *
     * @param  list<int>  $trackIds
     * @return array<int, Track>
     */
    private function visibleTracks(array $trackIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $trackIds)));

        if ($ids === []) {
            return [];
        }

        $viewer = Auth::user();
        $visible = [];

        // The scopes are dropped for the same reason as in the queue
        // rows: a track that was queued while it was visible stays
        // in the queue. The per-row predicate is the policy's
        // (`TrackPolicy::view`): public + unblocked persona, OR the
        // viewer manages the persona (a blocked persona behaves like
        // a private one towards its owners).
        foreach (Track::withoutGlobalScope('processed')->withoutGlobalScope('persona_not_blocked')->with('persona:id,slug,blocked_at')->whereIn('id', $ids)->get() as $track) {
            if (Gate::forUser($viewer)->allows('view', $track)) {
                $visible[(int) $track->id] = $track;
            }
        }

        return $visible;
    }

    public function render(): View
    {
        return view('livewire.player.global-player', [
            // Pass the queue to Alpine as initial state so the
            // JS layer can auto-advance to the next item on
            // 'finish' without a server roundtrip.
            'initialQueue' => $this->queue,
        ]);
    }
}
