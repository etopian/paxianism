<?php

namespace App\Models;

use App\Concerns\GeneratesUniqueTrackSlugs;
use App\Support\CoverColorExtractor;
use Database\Factories\TrackFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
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
 * @property string $audio_path
 * @property string $mime_type
 * @property int $size_bytes
 * @property int|null $duration_ms
 * @property string|null $waveform_path
 * @property string|null $cover_image_path
 * @property string|null $cover_dominant_color
 * @property string|null $cover_light_color
 * @property string|null $cover_dark_color
 * @property bool $is_public
 * @property int $plays_count
 * @property int $likes_count
 * @property int $reposts_count
 * @property int $comments_count
 * @property array<int, string>|null $tags
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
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
    'cover_dominant_color',
    'cover_light_color',
    'cover_dark_color',
    'is_public',
    'tags',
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
            'tags' => 'array',
            'size_bytes' => 'integer',
            'duration_ms' => 'integer',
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
     * A track is considered "processed" once the background job has
     * produced a waveform peaks JSON. While still null, the audio plays
     * but the waveform visualisation in Phase 3 will be unavailable.
     */
    public function isProcessed(): bool
    {
        return $this->waveform_path !== null;
    }

    /**
     * True when the cover has been processed and the
     * three cover-color columns are populated. The
     * Blade view's `:style` binding reads these
     * columns to build the hero gradient -- if
     * they're null, the gradient falls through to
     * the empty string and the hero uses its
     * default background.
     */
    public function hasCoverColors(): bool
    {
        return $this->cover_dominant_color !== null
            && $this->cover_light_color !== null
            && $this->cover_dark_color !== null;
    }

    /**
     * Extract the dominant color from the cover
     * image and save the dominant / light / dark
     * variants to the DB.
     *
     * Called from:
     *   - `Tracks\Upload::save()` -- right after the
     *     cover is stored to disk and the Track
     *     row is created.
     *   - `UpdateTrack::update()` -- right after a
     *     new cover is uploaded OR the existing
     *     cover is explicitly removed (in which
     *     case the three columns are nulled out).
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
     * The three saved columns are what the
     * `cardWaveform` Alpine factory's
     * `coverColors` state was, but server-side
     * (computed once at upload, not on every page
     * load). The Blade view reads them directly
     * via `$track->cover_*_color`; the JS factory
     * no longer does any extraction.
     */
    public function extractAndSaveCoverColors(): void
    {
        if ($this->cover_image_path === null || $this->cover_image_path === '') {
            // No cover -- clear any stale color
            // columns and bail. This is the path
            // hit when the user explicitly removes
            // the cover via the edit form.
            $this->cover_dominant_color = null;
            $this->cover_light_color = null;
            $this->cover_dark_color = null;
            $this->save();

            return;
        }

        $colors = CoverColorExtractor::extract($this->cover_image_path);

        if ($colors === null) {
            // Extraction failed. Leave the
            // columns as their current values
            // (which may already be null for a
            // new upload) -- the next save() in
            // the upload / update flow is a no-op
            // for these columns and the gradient
            // will degrade gracefully.
            //
            // The caller (Upload::save / UpdateTrack)
            // is responsible for the surrounding
            // save() call; this method just sets
            // the column values. Returning early
            // here means we don't trigger an
            // additional DB write just to set
            // three null columns.
            return;
        }

        $this->cover_dominant_color = $colors['dominant'];
        $this->cover_light_color = $colors['light'];
        $this->cover_dark_color = $colors['dark'];
        $this->save();
    }
}
