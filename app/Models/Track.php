<?php

namespace App\Models;

use App\Concerns\GeneratesUniqueTrackSlugs;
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
}
