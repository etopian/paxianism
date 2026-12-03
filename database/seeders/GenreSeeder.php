<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Genre;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * The genre catalogue.
 *
 * The upload form's "Genre" autocomplete offers exactly these
 * names, so the vocabulary is consistent across the site (and a
 * track's genre can be filtered on, joined, and counted).
 *
 * The seeder is idempotent: it upserts on the slug, so running it
 * again adds the new genres and leaves the existing rows (and
 * their track links) alone.
 */
class GenreSeeder extends Seeder
{
    /**
     * The genres offered by the upload form.
     *
     * @var array<int, string>
     */
    public const GENRES = [
        'Alternative',
        'Ambient',
        'Blues',
        'Classical',
        'Country',
        'Dance',
        'Disco',
        'Drum & Bass',
        'Dubstep',
        'Electronic',
        'Electro',
        'Experimental',
        'Folk',
        'Funk',
        'Garage',
        'Gospel',
        'Grime',
        'Hip-Hop',
        'House',
        'Indie',
        'Industrial',
        'Instrumental',
        'Jazz',
        'K-Pop',
        'Latin',
        'Lo-Fi',
        'Metal',
        'Motown',
        'Opera',
        'Pop',
        'Post-Punk',
        'Punk',
        'R&B',
        'Reggae',
        'Rock',
        'Singer-Songwriter',
        'Soul',
        'Soundtrack',
        'Spoken Word',
        'Techno',
        'Trance',
        'Trap',
        'Trip-Hop',
        'World',
    ];

    public function run(): void
    {
        foreach (self::GENRES as $name) {
            Genre::query()->updateOrCreate(
                ['slug' => Str::slug($name)],
                ['name' => $name],
            );
        }
    }
}
