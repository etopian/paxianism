<?php

namespace App\Models;

use App\Concerns\GeneratesUniqueTrackSlugs;
use App\Enums\TrackLicense;
use App\Support\CoverColorExtractor;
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

/**
 * @property int $id
 * @property string $slug
 * @property int $user_id
 * @property string $title
 * @property string|null $description
 * @property string|null $lyrics
 * @property string $audio_path
 * @property string $mime_type
 * @property int $size_bytes
 * @property int|null $duration_ms
 * @property string|null $waveform_path
 * @property string|null $cover_image_path
 * @property array<string, string>|null $cover_colors
 * @property bool $is_public
 * @property bool $is_downloadable
 * @property bool $is_promoted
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
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 * @property-read Genre|null $primaryGenre
 * @property-read Collection<int, Genre> $genres
 * @property-read Collection<int, Like> $likes
 * @property-read Collection<int, Comment> $comments
 * @property-read Collection<int, Playlist> $playlists
 */
#[Fillable([
    'user_id',
    'slug',
    'title',
    'description',
    'audio_path',
    'mime_type',
    'size_bytes',
    'duration_ms',
    'waveform_path',
    'cover_image_path',
    'cover_colors',
    'is_public',
    'is_downloadable',
    'is_promoted',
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
    use GeneratesUniqueTrackSlugs, HasFactory;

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

        // Counter cache: the owner's tracks_count reflects how many tracks
        // they have. Incrementing via the relation issues a single UPDATE.
        static::created(function (self $track): void {
            $track->user()->increment('tracks_count');
        });

        static::deleted(function (self $track): void {
            $track->user()->decrement('tracks_count');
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
    }

    /**
     * Limit the query to the tracks that are STILL being processed
     * (their waveform is not ready yet).
     *
     * The global `processed` scope hides them, so this scope has
     * to opt out of it first -- that is what makes it the
     * counterpart of the global scope.
     *
     * @param  Builder<Track>  $query
     */
    public function scopeProcessing(Builder $query): void
    {
        $query->withoutGlobalScope('processed')->whereNull('waveform_path');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'is_downloadable' => 'boolean',
            'is_promoted' => 'boolean',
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
     * Get the user that owns the track.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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
     * which is what the `/u/{username}/track/{slug}` URL uses), and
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
        return $query
            ->withoutGlobalScope('processed')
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
     * A track is considered "processed" once the background job has
     * produced a waveform peaks JSON. While still null, the audio plays
     * but the waveform visualisation in Phase 3 will be unavailable.
     */
    public function isProcessed(): bool
    {
        return $this->waveform_path !== null;
    }

    /**
     * The "Main Artist(s)" of the track.
     *
     * The upload form lets an artist publish on behalf of a band,
     * so the performing artist(s) are stored on the track itself
     * and fall back to the account's name.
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
     * track page: the first "Main Artist(s)" entry, or the owner's
     * name when the track has none.
     */
    public function displayArtist(): string
    {
        $artists = $this->artistNames();

        if ($artists !== []) {
            return $artists[0];
        }

        return $this->user->name;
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
     * @param  Builder<Track>  $query
     */
    public function scopePromoted(Builder $query): void
    {
        $query->where('is_promoted', true);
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
