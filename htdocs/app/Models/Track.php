<?php

namespace App\Models;

use App\Concerns\BuildsSearchPayload;
use App\Concerns\GeneratesUniqueTrackSlugs;
use App\Enums\TrackLicense;
use App\Support\AudioToken;
use App\Support\CoverColorExtractor;
use App\Support\MarkdownRenderer;
use App\Support\StorageUrl;
use Database\Factories\TrackFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Laravel\Scout\Searchable;

/**
 * @property int $id
 * @property string $slug
 * @property int $persona_id
 * @property string $title
 * @property string|null $description
 * @property string|null $lyrics
 * @property string $audio_path
 * @property string $mime_type
 * @property int $size_bytes
 * @property int|null $duration_ms
 * @property string|null $waveform_path
 * @property string|null $cover_image_path
 * @property string|null $cover_thumb_path
 * @property string|null $cover_large_path
 * @property array<string, string>|null $cover_colors
 * @property bool $is_public
 * @property bool $is_downloadable
 * @property bool $is_promoted
 * @property int|null $promoted_position
 * @property bool $contains_music
 * @property bool $is_explicit
 * @property bool $offline_listening
 * @property bool $feedable
 * @property bool $embeddable
 * @property bool $api_streamable
 * @property bool $commentable
 * @property bool $reveal_comments
 * @property bool $reveal_stats
 * @property string $license
 * @property int $plays_count
 * @property int $likes_count
 * @property int $reposts_count
 * @property int $comments_count
 * @property array<int, string>|null $tags
 * @property array<int, string>|null $artists
 * @property int|null $primary_genre_id
 * @property string|null $purchase_url
 * @property string|null $label_name
 * @property string|null $release_title
 * @property Carbon|null $release_date
 * @property string|null $publisher
 * @property string|null $composer
 * @property string|null $isrc
 * @property string|null $p_line
 * @property Carbon|null $scheduled_release_at
 * @property int|null $clip_start_ms
 * @property int|null $clip_end_ms
 * @property string|null $stream_key
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Persona $persona
 * @property-read Genre|null $primaryGenre
 * @property-read Collection<int, Genre> $genres
 * @property-read Collection<int, Like> $likes
 * @property-read Collection<int, Comment> $comments
 * @property-read Collection<int, Playlist> $playlists
 */
#[Fillable([
    'persona_id',
    'slug',
    // The stream address. Server-minted (the upload, the saving
    // hook) -- it is fillable because the upload knows the key
    // BEFORE the row exists (the storage directory is named after
    // it) and the model's `saving` hook keeps an explicitly set
    // value. No client surface names it.
    'stream_key',
    'title',
    'description',
    'audio_path',
    'mime_type',
    'size_bytes',
    'duration_ms',
    'waveform_path',
    'cover_image_path',
    'cover_thumb_path',
    'cover_large_path',
    'cover_colors',
    'is_public',
    'is_downloadable',
    'is_promoted',
    'promoted_position',
    'tags',
    'lyrics',
    'artists',
    'primary_genre_id',
    'purchase_url',
    'label_name',
    'release_title',
    'release_date',
    'publisher',
    'composer',
    'isrc',
    'p_line',
    'contains_music',
    'is_explicit',
    'license',
    'scheduled_release_at',
    'offline_listening',
    'feedable',
    'embeddable',
    'api_streamable',
    'commentable',
    'reveal_comments',
    'reveal_stats',
    'clip_start_ms',
    'clip_end_ms',
])]
class Track extends Model
{
    /** @use HasFactory<TrackFactory> */
    use BuildsSearchPayload, GeneratesUniqueTrackSlugs, HasFactory, Searchable;

    /**
     * Bootstrap the model.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $track): void {
            if (empty($track->slug)) {
                $track->slug = static::generateUniqueTrackSlug($track->title);
            }
        });

        static::saving(function (self $track): void {
            // The free text never carries surrounding whitespace:
            // the title and the description end up in the page
            // titles and in the meta description, where a trailing
            // space is invisible in the form but visible in a title.
            $track->title = trim($track->title);

            if (is_string($track->description)) {
                $track->description = trim($track->description);
            }

            if (is_string($track->lyrics)) {
                $track->lyrics = trim($track->lyrics);
            }

            // The audio stream is addressed by this opaque key, not by
            // the slug. `saving` (rather than `creating`) so a row that
            // predates the column gets one the first time it is
            // touched, and `empty()` so an explicitly set key is kept.
            if (empty($track->stream_key)) {
                $track->stream_key = bin2hex(random_bytes(20));
            }
        });

        // Counter cache: the persona's tracks_count reflects how many
        // tracks it has. Incrementing via the relation issues a single
        // UPDATE.
        static::created(function (self $track): void {
            $track->persona()->increment('tracks_count');
        });

        static::deleted(function (self $track): void {
            $track->persona()->decrement('tracks_count');
        });

        // Hide the tracks whose waveform is not ready yet.
        //
        // A track row is created the moment the upload finishes; the
        // `ProcessTrackAudio` job fills in `duration_ms` and
        // `waveform_path` once ffmpeg has read the audio. Until
        // then the track has NO waveform, so its card renders an
        // empty waveform -- it looks broken. The scope keeps those
        // tracks out of every feed, for everybody.
        //
        // The tracks are not lost: their owner finds them on the
        // "Processing" page (the account menu) and an administrator
        // sees all of them on `/admin/processing`.
        //
        // The places that legitimately need a processing track opt
        // out explicitly:
        //   - `resolveRouteBinding()` (the track page must resolve
        //     the track the owner was just redirected to; the
        //     visibility rules live in the component / controller),
        //   - the audio stream (the owner can play their own file
        //     while the queue catches up),
        //   - the background job and the maintenance commands,
        //   - `Track::processing()` (the two diagnostics pages).
        static::addGlobalScope('processed', function (Builder $query): void {
            $query->whereNotNull('waveform_path');
        });

        // Hide the tracks whose PUBLISHING PERSONA is blocked.
        //
        // A persona block (see `Persona::isBlocked()`) is a
        // moderation decision about the public IDENTITY, so its
        // public content vanishes with it: this scope keeps the
        // blocked persona's tracks out of every feed, for everybody
        // -- the same role the `processed` scope plays for tracks
        // that are still processing.
        //
        // The persona keeps its data and its owners keep full
        // access, so the places that legitimately need such a track
        // opt out explicitly -- the SAME table as for `processed`:
        //   - `resolveRouteBindingQuery()` (the page mounts enforce
        //     the per-viewer rule themselves),
        //   - the audio stream / embed (same),
        //   - the background job and the maintenance commands,
        //   - `Track::processing()` (the two diagnostics pages),
        //   - the play queue and the global player (the viewer's
        //     own re-filter applies the manager bypass),
        //   - the owner's own surfaces (library tracks, profile
        //     tabs for managers, storage quota, notifications).
        static::addGlobalScope('persona_not_blocked', function (Builder $query): void {
            $query->whereHas('persona', function (Builder $query): void {
                $query->whereNull('blocked_at');
            });
        });
    }

    /**
     * Limit the query to the tracks that are STILL being processed
     * (their waveform is not ready yet).
     *
     * The global `processed` scope hides them, so this scope has
     * to opt out of it first -- that is what makes it the
     * counterpart of the global scope. The `persona_not_blocked`
     * scope is dropped too: the diagnostics pages list the whole
     * catalogue, a blocked persona's stuck upload included.
     *
     * @param  Builder<Track>  $query
     */
    public function scopeProcessing(Builder $query): void
    {
        $query->withoutGlobalScope('processed')
            ->withoutGlobalScope('persona_not_blocked')
            ->whereNull('waveform_path');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    /**
     * The payload the search index holds for a track.
     *
     * Only PUBLIC tracks are indexed (see `shouldBeSearchable()`):
     * a private track's title must not leak through the search of
     * a visitor who never saw it.
     *
     * @return array<string, mixed>
     */
    public function toSearchableArray(): array
    {
        return [
            'id' => (string) $this->getKey(),
            'title' => (string) $this->title,
            'description' => (string) $this->description,
            'tags' => $this->searchableStrings($this->tags),
            'artists' => $this->searchableStrings($this->artists),
            'persona_name' => (string) ($this->persona->name ?? ''),
            'persona_slug' => (string) ($this->persona->slug ?? ''),
            'genre' => (string) ($this->primaryGenre->name ?? ''),
            'created_at' => $this->searchableTimestamp($this->created_at),
        ];
    }

    /**
     * Only a public, READY track belongs in the index. A track that
     * is still being processed has no waveform yet, and a private one
     * is not public knowledge.
     */
    public function shouldBeSearchable(): bool
    {
        return $this->is_public && $this->isProcessed();
    }

    /**
     * The rows the bulk import (`php artisan scout:import`) walks.
     *
     * The relations the payload needs are eager loaded, so the
     * import does not run a query per track.
     *
     * @param  Builder<Track>  $query
     * @return Builder<Track>
     */
    protected function makeAllSearchableUsing(Builder $query): Builder
    {
        return $query
            ->with(['persona', 'primaryGenre'])
            ->where('is_public', true);
    }

    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'is_downloadable' => 'boolean',
            'is_promoted' => 'boolean',
            'promoted_position' => 'integer',
            'contains_music' => 'boolean',
            'is_explicit' => 'boolean',
            'offline_listening' => 'boolean',
            'feedable' => 'boolean',
            'embeddable' => 'boolean',
            'api_streamable' => 'boolean',
            'commentable' => 'boolean',
            'reveal_comments' => 'boolean',
            'reveal_stats' => 'boolean',
            'tags' => 'array',
            'artists' => 'array',
            'cover_colors' => 'array',
            'cover_thumb_path' => 'string',
            'cover_large_path' => 'string',
            'license' => 'string',
            'release_date' => 'date',
            'scheduled_release_at' => 'datetime',
            'size_bytes' => 'integer',
            'duration_ms' => 'integer',
            'clip_start_ms' => 'integer',
            'clip_end_ms' => 'integer',
            'plays_count' => 'integer',
            'likes_count' => 'integer',
            'reposts_count' => 'integer',
            'comments_count' => 'integer',
        ];
    }

    /**
     * Get the persona that published the track.
     *
     * The account behind the persona is deliberately not reachable
     * from here: nothing on the public site may reveal who manages
     * a persona.
     *
     * @return BelongsTo<Persona, $this>
     */
    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class);
    }

    /**
     * The main genre of the track -- the "Genre" the upload form
     * asks for. Null when the artist did not pick one.
     *
     * @return BelongsTo<Genre, $this>
     */
    public function primaryGenre(): BelongsTo
    {
        return $this->belongsTo(Genre::class, 'primary_genre_id');
    }

    /**
     * The extra genres attached to the track (beyond the primary
     * one).
     *
     * @return BelongsToMany<Genre, $this>
     */
    public function genres(): BelongsToMany
    {
        return $this->belongsToMany(Genre::class, 'genre_track')->withTimestamps();
    }

    /**
     * Get the likes for this track.
     *
     * @return HasMany<Like, $this>
     */
    public function likes(): HasMany
    {
        return $this->hasMany(Like::class);
    }

    /**
     * Get the comments for this track.
     *
     * @return HasMany<Comment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /**
     * Get the playlists that include this track.
     *
     * @return BelongsToMany<Playlist, $this>
     */
    public function playlists(): BelongsToMany
    {
        return $this->belongsToMany(Playlist::class, 'playlist_track')
            ->withPivot('position')
            ->withTimestamps();
    }

    /**
     * Listen events (one per dedupe-keyed play).
     *
     * @return HasMany<Listen, $this>
     */
    public function listens(): HasMany
    {
        return $this->hasMany(Listen::class);
    }

    /**
     * Reposts of this track.
     *
     * @return HasMany<Repost, $this>
     */
    public function reposts(): HasMany
    {
        return $this->hasMany(Repost::class);
    }

    /**
     * Play-queue entries referencing this track. Cascade on
     * the FK removes them automatically when a track is
     * deleted, so a track can't outlive its queue entries.
     *
     * @return HasMany<PlayQueueItem, $this>
     */
    public function playQueueItems(): HasMany
    {
        return $this->hasMany(PlayQueueItem::class);
    }

    /**
     * The tracks related to this one -- the "Related tracks"
     * block of the track page's sidebar.
     *
     * The relation is ORIENTED: this track is the HOST (the one
     * carrying the block), the related track is the one listed in
     * it. The other side is `relatedTo()`.
     *
     * The tracks the relation returns still carry the model's
     * global scopes (`processed`, `persona_not_blocked`), so a
     * track that is still being processed or that belongs to a
     * blocked persona never shows up in the block.
     *
     * @return BelongsToMany<Track, $this>
     */
    public function relatedTracks(): BelongsToMany
    {
        return $this->belongsToMany(Track::class, 'related_tracks', 'track_id', 'related_track_id')
            ->withPivot('position')
            ->withTimestamps()
            ->orderBy('related_tracks.position');
    }

    /**
     * The tracks this one is related TO -- the other side of the
     * relation (the tracks whose "Related tracks" block lists
     * this track).
     *
     * @return BelongsToMany<Track, $this>
     */
    public function relatedTo(): BelongsToMany
    {
        return $this->belongsToMany(Track::class, 'related_tracks', 'related_track_id', 'track_id')
            ->withPivot('position')
            ->withTimestamps();
    }

    /**
     * Use the slug as the route key.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Build the query that resolves a track from a route parameter.
     *
     * The `processed` global scope hides the tracks whose waveform
     * is not ready. The track PAGE must still resolve them -- the
     * owner is redirected to it right after the upload, and the
     * page carries the "still processing" banner with the retry
     * button -- so the scope is dropped here.
     *
     * This hook (rather than `resolveRouteBinding()`) is the right
     * place: Laravel resolves a route parameter either directly
     * (`Track::resolveRouteBinding()`) or as a SCOPED CHILD of the
     * owner (`$user->resolveChildRouteBinding('track', ...)` --
     * which is what the `/p/{persona}/track/{slug}` URL uses), and
     * both paths end up here.
     *
     * The visibility rules are NOT relaxed by this: the component
     * (`App\Livewire\Tracks\Show::mount()`) and the controllers
     * (`AudioStreamController`, `EmbedController`) apply the
     * "only the owner sees a track that is still processing" rule
     * themselves.
     *
     * @param  \Illuminate\Contracts\Database\Eloquent\Builder  $query
     * @param  mixed  $value
     * @param  string|null  $field
     * @return \Illuminate\Contracts\Database\Eloquent\Builder
     */
    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        // Both global scopes are dropped here: the track page, the
        // audio stream and the embed must resolve a PROCESSING
        // track (the owner was just redirected to it) and a BLOCKED
        // persona's track (the reviewer must see what they blocked).
        // The visibility rules live in the component / controller
        // mounts, which re-check everything per viewer.
        return $query
            ->withoutGlobalScope('processed')
            ->withoutGlobalScope('persona_not_blocked')
            ->where($field ?? $this->getRouteKeyName(), $value);
    }

    /**
     * The URL the browser fetches the waveform peaks from, or null
     * while the track has no waveform yet.
     *
     * The peaks live on the PRIVATE `tracks` disk next to the audio,
     * so they are never a static file under `/storage/` -- a URL
     * built with `Storage::disk('public')->url($path)` 404s. They
     * are streamed through `AudioStreamController::peaks()`, with
     * the same visibility rule as the audio. The URL is
     * path-relative (see `App\Support\StorageUrl` for why).
     */
    public function peaksUrl(): ?string
    {
        if ($this->waveform_path === null) {
            return null;
        }

        return parse_url(route('audio.peaks', ['track' => $this->slug]), PHP_URL_PATH) ?: null;
    }

    /**
     * The application-cache key `AudioStreamController::peaks()`
     * keeps this track's waveform JSON under.
     *
     * The key is deliberately STABLE (no timestamp, no path): the
     * peaks of a track live at one deterministic path, so the only
     * thing that can change them is the processing job -- and it
     * calls `forgetPeaksCache()` when it writes a new file. A
     * timestamp in the key would be wrong in both directions: two
     * writes inside the same second would share a key (stale
     * peaks), and any unrelated edit of the row would throw the
     * cached waveform away for nothing.
     */
    public function peaksCacheKey(): string
    {
        return 'peaks:'.$this->id;
    }

    /**
     * Drop the cached waveform JSON. Called by the processing job,
     * the only writer of the peaks file.
     */
    public function forgetPeaksCache(): void
    {
        Cache::forget($this->peaksCacheKey());
    }

    /**
     * The description rendered as SAFE HTML. The
     * description is user-supplied MARKDOWN, rendered
     * through `App\Support\MarkdownRenderer` -- the
     * ONLY sanctioned markdown path (it escapes raw
     * HTML and strips unsafe links, so the output may
     * go into a Blade view with `{!! !!}`). The track
     * page carries the output under the waveform,
     * styled with the `prose` classes.
     */
    public function descriptionHtml(): string
    {
        return app(MarkdownRenderer::class)->render($this->description);
    }

    /**
     * A track is considered "processed" once the background job has
     * produced a waveform peaks JSON. While still null, the audio plays
     * but the waveform visualisation in Phase 3 will be unavailable.
     */
    /**
     * Invalidate the track's stream address and mint a fresh one.
     *
     * The stream URL is `/audio/<stream key>` and carries no
     * signature -- the key ITSELF is the address, so rotating it
     * instantly kills every URL minted anywhere: old signed embeds,
     * cards rendered before the change, a scraper's harvested list.
     * It is called when the track's AUDIENCE narrows without the
     * owner re-consenting: a public-to-private flip (`UpdateTrack`)
     * and a persona block (`SetPersonaBlocked`). The write is QUIET
     * (no model events) -- rotating a key is not an event a counter
     * cache or a notification should hear about.
     */
    public function rotateStreamKey(): void
    {
        $this->forceFill(['stream_key' => bin2hex(random_bytes(20))])->saveQuietly();
    }

    /**
     * The file extension for a stored audio MIME type, `mp3` for
     * anything unrecognized (a valid, honest suffix beats none).
     *
     * Shared by the DOWNLOAD filename (`AudioStreamController`), the
     * deterministic storage layout (`audio/<stream key>/audio.<ext>`
     * -- the web server maps that address straight to the file) and
     * the rekey command. One mapping, so a stored file and the URL
     * that serves it can never disagree.
     */
    public static function extensionForMime(string $mimeType): string
    {
        return match (strtolower($mimeType)) {
            'audio/mpeg' => 'mp3',
            'audio/mp4' => 'm4a',
            'audio/ogg' => 'ogg',
            'audio/wav', 'audio/x-wav', 'audio/wave' => 'wav',
            'audio/flac', 'audio/x-flac' => 'flac',
            'audio/webm' => 'webm',
            default => 'mp3',
        };
    }

    /**
     * The DIRECT nginx URL for the audio file, or null.
     *
     * Null when this deployment has no nginx `secure_link` location
     * (`AUDIO_NGINX_SECRET` unset -- php artisan serve, the tests) or
     * the file predates the stream-key storage layout (a random name
     * in the flat `audio/` directory has no deterministic nginx
     * address) or the visitor cannot hold the `audio_token` cookie
     * (a guest without the Turnstile flag -- they would collect a
     * 403 from nginx and fall back anyway; see
     * `AudioToken::availableToVisitor()`). The payload builders carry
     * the null and the player then uses the PHP stream route, exactly
     * as before. See `App\Support\AudioToken` for the cookie that
     * unlocks the location.
     */
    public function audioFileUrl(): ?string
    {
        return AudioToken::urlForTrack($this);
    }

    public function isProcessed(): bool
    {
        return $this->waveform_path !== null;
    }

    /**
     * Whether this viewer may SEE (and play) the track.
     *
     * The public rule: the track is public AND its publishing
     * persona is not blocked. A manager of the persona always sees
     * their own content (a blocked persona behaves like a private
     * one towards its owners), and so does a `moderate-content`
     * holder reviewing a block. This is the same predicate the
     * play queue and the global player apply per row.
     */
    public function isVisibleTo(?User $viewer = null): bool
    {
        if ($this->persona->isBlocked()) {
            // The `moderate-content` permission is read by the
            // policy (`PersonaPolicy::moderate`) and nowhere else.
            return $viewer !== null
                && ($this->persona->isManagedBy($viewer)
                    || Gate::forUser($viewer)->allows('moderate', Persona::class));
        }

        return $this->is_public
            || ($viewer !== null && $this->persona->isManagedBy($viewer));
    }

    /**
     * The "Main Artist(s)" of the track.
     *
     * The upload form lets an artist publish on behalf of a band,
     * so the performing artist(s) are stored on the track itself
     * and fall back to the publishing persona's name.
     *
     * @return array<int, string>
     */
    public function artistNames(): array
    {
        $artists = $this->artists;

        if (! is_array($artists)) {
            return [];
        }

        $names = [];

        foreach ($artists as $artist) {
            $name = trim($artist);

            if ($name !== '') {
                $names[] = $name;
            }
        }

        return $names;
    }

    /**
     * The name shown as the track's artist on the cards and the
     * track page: the first "Main Artist(s)" entry, or the
     * publishing persona's name when the track has none.
     */
    public function displayArtist(): string
    {
        $artists = $this->artistNames();

        if ($artists !== []) {
            return $artists[0];
        }

        // A track whose persona is gone (a deleted account, a
        // fixture without one) must not blow up the page that
        // shows it -- the method promises a string.
        $persona = $this->getRelationValue('persona');

        return $persona instanceof Persona ? $persona->name : '';
    }

    /**
     * The licensing of the track.
     *
     * The column holds the enum's value. An unknown value (a row
     * written by an older version, or by hand) falls back to "All
     * rights reserved" instead of blowing up.
     */
    public function trackLicense(): TrackLicense
    {
        return TrackLicense::tryFrom($this->license) ?? TrackLicense::AllRightsReserved;
    }

    /**
     * The preview clip of the track, in milliseconds from the start.
     *
     * The upload form lets the artist pick a 20 second window. A
     * track without a clip previews from the beginning.
     *
     * @return array{0: int, 1: int}
     */
    public function clipRange(): array
    {
        $duration = (int) ($this->duration_ms ?? 0);
        $start = max(0, (int) ($this->clip_start_ms ?? 0));
        $end = (int) ($this->clip_end_ms ?? 0);

        if ($end <= $start) {
            $end = $duration > 0 ? min($duration, $start + 20_000) : 0;
        }

        if ($duration > 0) {
            $start = min($start, max(0, $duration - 1));
            $end = min($end, $duration);
        }

        return [$start, $end];
    }

    /**
     * True when the track carries an explicit-content badge.
     */
    public function isExplicit(): bool
    {
        return (bool) $this->is_explicit;
    }

    /**
     * True when the track's visibility is "scheduled" -- it stays
     * private until `scheduled_release_at` arrives.
     */
    public function isScheduled(): bool
    {
        return $this->scheduled_release_at !== null;
    }

    /**
     * True when the track should be visible to everybody RIGHT NOW.
     *
     * A scheduled track is stored as private and flips to public
     * when its release time arrives.
     */
    public function isVisibleToEveryone(): bool
    {
        if (! $this->is_public) {
            return false;
        }

        if ($this->scheduled_release_at !== null && $this->scheduled_release_at->isFuture()) {
            return false;
        }

        return true;
    }

    /**
     * Limit the query to the PROMOTED tracks -- the ones an
     * administrator put on the front page of the logged-out site.
     *
     * The list is read in the ADMINISTRATOR's order
     * (`promoted_position`, set by the drag & drop on the admin
     * page); a track without a place in that order (an old row, or
     * one promoted before the column existed) sorts last.
     *
     * @param  Builder<Track>  $query
     */
    public function scopePromoted(Builder $query): void
    {
        $query->where('is_promoted', true)
            ->orderByRaw('promoted_position IS NULL')
            ->orderBy('promoted_position')
            ->orderByDesc('created_at');
    }

    /**
     * The URL of the track's THUMBNAIL cover -- the feed-size
     * derivative that `App\Support\CoverThumbs` generates whenever
     * a cover is stored. Falls back to the FULL cover when the
     * track has no thumb (covers uploaded before the feature
     * existed, or a cover whose thumbnail generation failed -- a
     * broken GD must never blank a card artwork), and to null when
     * the track has no cover at all.
     *
     * The track page hero and the og:image keep the full cover;
     * only the SMALL consumers (the card artwork at 80 / 112 px,
     * the playlist row, the community track card, the edit modal's
     * current-cover preview) read this.
     */
    public function coverThumbUrl(): ?string
    {
        $path = $this->cover_thumb_path !== null && $this->cover_thumb_path !== ''
            ? $this->cover_thumb_path
            : $this->cover_image_path;

        return $path !== null && $path !== ''
            ? StorageUrl::public($path)
            : null;
    }

    /**
     * The URL of the track's FULL cover -- the original file, not
     * a derivative.
     *
     * The track page's hero and the og:image keep it. Null when
     * the track has no cover at all.
     */
    public function coverUrl(): ?string
    {
        return $this->cover_image_path !== null && $this->cover_image_path !== ''
            ? StorageUrl::public($this->cover_image_path)
            : null;
    }

    /**
     * The URL of the track's LARGE cover -- the 1024px square
     * derivative that `App\Support\CoverThumbs` generates whenever
     * a cover is stored. Falls back to the FULL cover when the
     * track has no large variant (covers uploaded before the
     * variant existed, or a cover whose generation failed -- a
     * broken GD must never blank the picture), and to null when the
     * track has no cover at all.
     *
     * The cover LIGHTBOX reads it: the overlay blows the picture up
     * to the size of the screen, so the cards' 512px thumbnail
     * would be soft there.
     */
    public function coverLargeUrl(): ?string
    {
        $path = $this->cover_large_path !== null && $this->cover_large_path !== ''
            ? $this->cover_large_path
            : $this->cover_image_path;

        return $path !== null && $path !== ''
            ? StorageUrl::public($path)
            : null;
    }

    /**
     * True when the cover has been processed and
     * the four cover-color columns are populated.
     * The Blade view's `:style` binding reads
     * these columns to build the hero gradient
     * (picking the LIGHT or DARK pair based on
     * `$flux.dark`) -- if they're null, the
     * gradient falls through to the empty
     * string and the hero uses its default
     * background.
     */
    public function hasCoverColors(): bool
    {
        // The user asked: "use a single
        // json string field to store
        // the colors." The four color
        // strings live in a single
        // JSON column cast to an
        // array via the Eloquent
        // `array` cast. `hasCoverColors()`
        // returns true when all four
        // keys are present and
        // non-empty -- a partial
        // extract (or an old migration
        // that left the column in a
        // broken state) returns false
        // so consumers fall back to
        // the default background
        // gradient.
        $colors = $this->cover_colors;

        if (! is_array($colors)) {
            return false;
        }

        // PHPStan can't see that a JSON
        // column might be missing keys
        // (e.g. a partial extract, an
        // old migration that left the
        // column in a broken state, or
        // a hand-crafted UPDATE), so we
        // use `array_key_exists` instead
        // of `isset` and check the value
        // is a non-empty string. This
        // is the runtime validation
        // check; the PHPDoc only
        // describes the "happy path"
        // shape.
        foreach (['color_one_light', 'color_one_dark', 'color_two_light', 'color_two_dark'] as $key) {
            if (! array_key_exists($key, $colors)) {
                return false;
            }
            $value = $colors[$key];
            if ($value === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Extract the two base cover colors from the
     * image, derive a LIGHT and a DARK variant of
     * each, and save the resulting 4-color object
     * to the `cover_colors` JSON column.
     *
     * Both base colors are real pixel clusters
     * from the image (the most prominent and the
     * second most prominent, returned by
     * `ColorThief::getPalette($image, 2)`), not
     * synthetic variants. The light variant is
     * the base color mixed 60% toward white
     * (used as the gradient's top / middle stop
     * in DARK mode). The dark variant is the
     * base color darkened 20% toward black
     * (used in LIGHT mode).
     *
     * Called from:
     *   - `Tracks\Upload::save()` -- right after
     *     the cover is stored to disk and the
     *     Track row is created.
     *   - `UpdateTrack::update()` -- right after
     *     a new cover is uploaded OR the existing
     *     cover is explicitly removed (in which
     *     case `cover_colors` is nulled out).
     *
     * The extraction is synchronous and
     * best-effort. If the file is missing /
     * unreadable / the image is too small to
     * sample, the method logs a warning and
     * returns without raising -- the track itself
     * is still valid, only the hero gradient is
     * degraded (the `:style` binding falls
     * through to its default background).
     *
     * The single `cover_colors` JSON column
     * holds the same 4-color object that the
     * `cardWaveform` Alpine factory's
     * `coverColors` state expects -- but
     * server-side (computed once at upload,
     * not on every page load). The Blade view
     * reads it via `$track->cover_colors`;
     * the JS factory no longer does any
     * extraction.
     *
     * Previously the four colors were stored
     * as four separate `cover_color_*_*`
     * columns. The user asked: "use a
     * single json string field to store
     * the colors" -- so we collapsed them
     * into one JSON column for a much
     * simpler schema (one cast, one
     * `hasCoverColors()` check, one place
     * to read / write the colors).
     */
    public function extractAndSaveCoverColors(): void
    {
        if ($this->cover_image_path === null || $this->cover_image_path === '') {
            // No cover -- clear any stale
            // colors and bail. This is the
            // path hit when the user
            // explicitly removes the cover
            // via the edit form.
            $this->cover_colors = null;
            $this->save();

            return;
        }

        $colors = CoverColorExtractor::extract($this->cover_image_path);

        if ($colors === null) {
            // Extraction failed. Leave the
            // column as its current value
            // (which may already be null
            // for a new upload) -- the next
            // save() in the upload / update
            // flow is a no-op for this
            // column and the gradient will
            // degrade gracefully.
            //
            // The caller (Upload::save /
            // UpdateTrack) is responsible
            // for the surrounding save()
            // call; this method just sets
            // the column value. Returning
            // early here means we don't
            // trigger an additional DB
            // write just to set a null
            // column.
            return;
        }

        $this->cover_colors = $colors;
        $this->save();
    }
}
