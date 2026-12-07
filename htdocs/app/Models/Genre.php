<?php

namespace App\Models;

use Database\Factories\GenreFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A genre -- the main category of a track ("Genre" in the upload
 * form).
 *
 * The catalogue is seeded (see `Database\Seeders\GenreSeeder`) so
 * the form always offers the same vocabulary. A track points at one
 * genre through `tracks.primary_genre_id` and may carry extra
 * genres through the `genre_track` pivot.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property-read Collection<int, Track> $tracks
 */
#[Fillable([
    'name',
    'slug',
])]
class Genre extends Model
{
    /** @use HasFactory<GenreFactory> */
    use HasFactory;

    /**
     * The tracks that carry this genre.
     *
     * @return BelongsToMany<Track, $this>
     */
    public function tracks(): BelongsToMany
    {
        return $this->belongsToMany(Track::class, 'genre_track')->withTimestamps();
    }

    /**
     * Limit the query to the genres whose name matches the search
     * term. Used by the genre search box in the upload form.
     *
     * @param  Builder<Genre>  $query
     */
    public function scopeMatching(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);

        if ($term === '') {
            return;
        }

        $query->where('name', 'like', '%'.$term.'%');
    }
}
