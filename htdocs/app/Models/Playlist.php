<?php

namespace App\Models;

use App\Concerns\BuildsSearchPayload;
use Database\Factories\PlaylistFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Scout\Searchable;

/**
 * @property int $id
 * @property string $slug
 * @property int $persona_id
 * @property string $title
 * @property string|null $description
 * @property string|null $banner_path
 * @property bool $is_public
 * @property bool $is_album
 * @property bool $is_trending
 * @property int|null $trending_position
 * @property \Carbon\Carbon|null $release_date
 * @property int $tracks_count
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Persona $persona
 * @property-read Collection<int, Track> $tracks
 */
#[Fillable(['slug', 'persona_id', 'title', 'description', 'banner_path', 'is_public', 'is_album', 'is_trending', 'trending_position', 'release_date'])]
class Playlist extends Model
{
    /** @use HasFactory<PlaylistFactory> */
    use BuildsSearchPayload, HasFactory, Searchable;

    /**
     * Bootstrap the model.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $playlist): void {
            if (empty($playlist->slug)) {
                $playlist->slug = static::generateUniquePlaylistSlug($playlist->title);
            }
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
            'is_album' => 'boolean',
            'is_trending' => 'boolean',
            'trending_position' => 'integer',
            'release_date' => 'date',
            'tracks_count' => 'integer',
        ];
    }

    /**
     * The albums: the releases (a fixed tracklist with a cover
     * and a release date).
     *
     * @param  Builder<Playlist>  $query
     * @return Builder<Playlist>
     */
    /**
     * The payload the search index holds for a playlist.
     *
     * @return array<string, mixed>
     */
    public function toSearchableArray(): array
    {
        return [
            'id' => (string) $this->getKey(),
            'title' => (string) $this->title,
            'description' => (string) $this->description,
            'persona_name' => (string) ($this->persona->name ?? ''),
            'is_album' => (bool) $this->is_album,
            'created_at' => $this->searchableTimestamp($this->created_at),
        ];
    }

    /**
     * Only a PUBLIC playlist (an album or a playlist) belongs in the
     * index.
     */
    public function shouldBeSearchable(): bool
    {
        return (bool) $this->is_public;
    }

    /**
     * The rows the bulk import (`php artisan scout:import`) walks.
     *
     * @param  Builder<Playlist>  $query
     * @return Builder<Playlist>
     */
    protected function makeAllSearchableUsing(Builder $query): Builder
    {
        return $query->with('persona')->where('is_public', true);
    }

    /**
     * The albums: the releases.
     *
     * @param  Builder<Playlist>  $query
     * @return Builder<Playlist>
     */
    public function scopeAlbums(Builder $query): Builder
    {
        return $query->where('is_album', true);
    }

    /**
     * The playlists: the curations.
     *
     * @param  Builder<Playlist>  $query
     * @return Builder<Playlist>
     */
    public function scopePlaylists(Builder $query): Builder
    {
        return $query->where('is_album', false);
    }

    /**
     * The TRENDING albums: the curated row at the top of the front
     * page ("Hear what's trending"), in the administrator's order.
     *
     * A row without a position sorts LAST (`trending_position IS
     * NULL` first in the ORDER BY, so the ones that have a place
     * come first), and the newest is the tie-breaker.
     *
     * @param  Builder<Playlist>  $query
     * @return Builder<Playlist>
     */
    public function scopeTrending(Builder $query): Builder
    {
        return $query->where('is_trending', true)
            ->orderByRaw('trending_position IS NULL')
            ->orderBy('trending_position')
            ->orderByDesc('created_at');
    }

    /**
     * Is this an album (a release) rather than a playlist (a
     * curation)?
     */
    public function isAlbum(): bool
    {
        return (bool) $this->is_album;
    }

    /**
     * Is this album in the curated "Hear what's trending" row?
     */
    public function isTrending(): bool
    {
        return (bool) $this->is_trending;
    }

    /**
     * Get the persona that owns the playlist.
     *
     * @return BelongsTo<Persona, $this>
     */
    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class);
    }

    /**
     * Get the tracks in this playlist, ordered by position.
     *
     * @return BelongsToMany<Track, $this>
     */
    public function tracks(): BelongsToMany
    {
        return $this->belongsToMany(Track::class, 'playlist_track')
            ->withPivot('position')
            ->withTimestamps()
            ->orderBy('playlist_track.position');
    }

    /**
     * Use the slug as the route key.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Generate a unique playlist slug from a title.
     *
     * Mirrors the same uniqueness pattern used by `Track` / `Team`. Playlists
     * are not soft-deleted in this MVP, so we don't need withTrashed().
     */
    protected static function generateUniquePlaylistSlug(string $title, ?int $excludeId = null): string
    {
        $defaultSlug = Str::slug($title) ?: 'playlist';

        $query = static::query()
            ->where(function ($query) use ($defaultSlug): void {
                $query->where('slug', $defaultSlug)
                    ->orWhere('slug', 'like', $defaultSlug.'-%');
            });

        if ($excludeId) {
            $query->where('id', '!=', $excludeId);
        }

        $existing = $query->pluck('slug');

        $maxSuffix = $existing
            ->map(function (string $slug) use ($defaultSlug): ?int {
                if ($slug === $defaultSlug) {
                    return 0;
                } elseif (preg_match('/^'.preg_quote($defaultSlug, '/').'-(\d+)$/', $slug, $matches)) {
                    return (int) $matches[1];
                }

                return null;
            })
            ->filter(fn (?int $suffix): bool => $suffix !== null)
            ->max() ?? 0;

        return $existing->isEmpty()
            ? $defaultSlug
            : $defaultSlug.'-'.($maxSuffix + 1);
    }
}
