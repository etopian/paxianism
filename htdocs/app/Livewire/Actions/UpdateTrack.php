<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Livewire\Tracks\Upload as UploadComponent;
use App\Models\Track;
use App\Support\CoverColorExtractor;
use App\Support\CoverThumbs;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * Update a track's metadata. Authorization is delegated to
 * `TrackPolicy@update`, so only the owner can invoke this action.
 *
 * Editable fields:
 *   - title (required, max 255)
 *   - description (nullable, max 5000)
 *   - lyrics (nullable, max 20000) — plain text, edited in the
 *     edit modal's "Lyrics" tab and shown in the lyrics modal
 *   - tags (comma-separated string, parsed into a deduplicated array)
 *   - is_public (boolean)
 *   - is_downloadable (boolean) — owner-controlled flag that
 *     determines whether the track card's "More" dropdown
 *     exposes a "Download" entry. Streaming the audio file
 *     is always allowed for public tracks (it's a public
 *     URL), but the explicit download affordance — with
 *     `Content-Disposition: attachment` so the browser
 *     saves the file — is opt-in via this flag.
 *   - cover_image_path (optional replacement; pass null explicitly
 *     with $removeCover = true to delete the current cover without
 *     uploading a new one)
 *   - the metadata the upload form collects: the main artist(s),
 *     the genre, the license, the explicit flag, and the advanced
 *     details (buy link, label, release, publisher, composer,
 *     ISRC, P line).
 *
 * NOT editable here (would require re-processing):
 *   - audio_path, mime_type, size_bytes, duration_ms, waveform_path
 *
 * When a new cover is uploaded, the old file is deleted from the
 * public disk after the DB row is updated. Same for the explicit
 * remove-cover path. The action never deletes a file before the
 * DB write commits, so a mid-operation crash can't leave the row
 * pointing at a deleted file.
 */
class UpdateTrack
{
    /**
     * @param  array{title:string,description:?string,lyrics:?string,tags:array<int,string>,slug:string,is_public:bool,is_downloadable:bool,artists?:array<int,string>,primary_genre_id?:?int,license?:string,is_explicit?:bool,contains_music?:bool,purchase_url?:?string,label_name?:?string,release_title?:?string,release_date?:?string,publisher?:?string,composer?:?string,isrc?:?string,p_line?:?string}  $data
     * @param  array<string, string>|null  $coverColors  the artist's OWN
     *                                                   colors (the four
     *                                                   keys of the
     *                                                   `cover_colors`
     *                                                   column). Null
     *                                                   means "no opinion":
     *                                                   the colors are
     *                                                   extracted from the
     *                                                   cover.
     */
    public function update(
        Track $track,
        array $data,
        ?UploadedFile $cover = null,
        bool $removeCover = false,
        ?array $coverColors = null,
    ): void {
        $user = Auth::user();

        if ($user === null) {
            throw new AuthorizationException('Authentication required.');
        }

        if ($user->cannot('update', $track)) {
            throw new AuthorizationException('You can only edit your own tracks.');
        }

        $oldCoverPath = $track->cover_image_path;

        // The audience the track had BEFORE this edit. Narrowing it
        // (public -> private) rotates the stream key below, which
        // kills every `/audio/<key>` URL minted anywhere -- the
        // unsigned stream model needs this to keep revocation
        // instant.
        $wasPublic = (bool) $track->is_public;

        $track->fill([
            'title' => $data['title'],
            'description' => $data['description'] !== null && $data['description'] !== ''
                ? $data['description']
                : null,
            // Empty lyrics are stored as NULL (not as an empty
            // string), so "no lyrics" is one state and not two.
            'lyrics' => $data['lyrics'] !== null && trim($data['lyrics']) !== ''
                ? $data['lyrics']
                : null,
            'tags' => $data['tags'],
            'slug' => $data['slug'],
            'is_public' => $data['is_public'],
            'is_downloadable' => $data['is_downloadable'],
        ]);

        // The metadata the upload form collects. Every key is
        // optional, so a caller that only wants to change the
        // title leaves the rest untouched.
        if (array_key_exists('artists', $data)) {
            $track->artists = $data['artists'] !== [] ? $data['artists'] : null;
        }

        if (array_key_exists('primary_genre_id', $data)) {
            $track->primary_genre_id = $data['primary_genre_id'];
        }

        if (array_key_exists('license', $data)) {
            $track->license = $data['license'];
        }

        if (array_key_exists('is_explicit', $data)) {
            $track->is_explicit = (bool) $data['is_explicit'];
        }

        if (array_key_exists('contains_music', $data)) {
            $track->contains_music = (bool) $data['contains_music'];
        }

        foreach ([
            'purchase_url',
            'label_name',
            'release_title',
            'publisher',
            'composer',
            'isrc',
            'p_line',
        ] as $column) {
            if (! array_key_exists($column, $data)) {
                continue;
            }

            $value = $data[$column];
            $track->{$column} = ($value !== null && $value !== '') ? $value : null;
        }

        // The release date is cast to a date, so it takes a
        // Carbon instance (an empty value means "no date").
        if (array_key_exists('release_date', $data)) {
            $releaseDate = $data['release_date'];
            $track->release_date = ($releaseDate !== null && $releaseDate !== '')
                ? Carbon::parse($releaseDate)
                : null;
        }

        if ($removeCover) {
            $track->cover_image_path = null;
            $track->cover_thumb_path = null;
            $track->cover_large_path = null;
        } elseif ($cover !== null) {
            $newCoverPath = $cover->store('covers', 'public');
            // store() returns string|false; treat false as a
            // hard failure (disk full, read-only FS, etc.) and
            // bail before we write a row pointing at nothing.
            if ($newCoverPath === false) {
                throw new \RuntimeException(sprintf(
                    'The cover image could not be saved to disk. This is usually a disk permission or quota issue. Please check storage/logs/laravel.log and try again.',
                ));
            }
            // Mirror the post-store verification from Upload so a
            // failed write doesn't leave the row pointing at nothing.
            (new UploadComponent)->verifyFilePersisted(
                $newCoverPath,
                (int) $cover->getSize(),
                'cover image',
                'public',
            );
            $track->cover_image_path = $newCoverPath;
            // The feed-size thumbnail for the card artwork and the
            // large variant for the cover lightbox. A failure here
            // is logged by `CoverThumbs` and stores null -- the
            // card falls back to the full cover, and the next
            // cover edit tries again.
            $track->cover_thumb_path = CoverThumbs::generate($newCoverPath);
            $track->cover_large_path = CoverThumbs::generateLarge($newCoverPath);
        }

        // The artist's OWN colors (the edit modal's color pickers).
        // They are merged over the track's current ones -- a color
        // the artist did not touch (or that came in empty) keeps the
        // value the cover produced.
        //
        // The merge happens BEFORE the save, so the colors land in
        // the same write as the rest of the edit. When the artist
        // chose colors, the extraction below is skipped: their
        // choice is the point.
        $customColors = $this->mergeCoverColors($track, $coverColors);

        if ($customColors !== null) {
            $track->cover_colors = $customColors;
        }

        $track->save();

        // The track went private: everyone who harvested the key while
        // it was public loses access NOW, not "when their URL
        // expires" (there is no expiry any more -- the key is the
        // address). The owner's own URLs keep working: their next page
        // render carries the fresh key.
        if ($wasPublic && ! $track->is_public) {
            $track->rotateStreamKey();
        }

        // The genre pivot mirrors the primary genre, so the
        // "tracks in this genre" queries work without a join on
        // `primary_genre_id`.
        if (array_key_exists('primary_genre_id', $data)) {
            $track->genres()->sync(array_filter([$track->primary_genre_id]));
        }

        // Only after the DB commit do we delete the old cover file.
        // If a new cover was uploaded, $oldCoverPath is the
        // previous file; if removeCover was set, it's the same
        // file we just nulled out. Either way, the old file is
        // now orphaned and safe to remove.
        if ($oldCoverPath !== null && $oldCoverPath !== '' && $oldCoverPath !== $track->cover_image_path) {
            $disk = Storage::disk('public');
            if ($disk->exists($oldCoverPath)) {
                $disk->delete($oldCoverPath);
            }
            // The thumbnail is derived from the cover path (same
            // basename, one directory deeper -- see `CoverThumbs`),
            // so it goes away with the cover it was made from.
            CoverThumbs::deleteForCover($oldCoverPath);
        }

        // Re-extract the cover colors if the cover
        // image changed (new upload, or explicit
        // removal). The user asked:
        // "updating the image should
        // generate a new gradient and save
        // it." The two `cover_color_*`
        // columns are what the track page
        // hero gradient and the WaveSurfer
        // waveform tinting read on first
        // paint -- they need to be in sync
        // with the current cover image,
        // otherwise the gradient would still
        // match the OLD cover, not the new
        // one the user just selected.
        //
        // The guard is `$oldCoverPath !==
        // $track->cover_image_path`: a
        // no-op edit (title / description /
        // tags / visibility only) does NOT
        // re-extract, because the existing
        // colors are already correct.
        // Re-extracting on every metadata
        // edit would (a) cost ~50-200 ms
        // per save for no reason and (b)
        // risk a race against the cover
        // file if it were ever swapped on
        // disk independently.
        //
        // When the user explicitly removes
        // the cover (the "Remove current
        // cover" checkbox), the path is
        // now null and
        // `extractAndSaveCoverColors()`
        // clears the two color columns
        // (otherwise the hero would render
        // a gradient with no image behind
        // it). The two paths are unified
        // through the one guard so both
        // "replaced" and "removed" share
        // the same code.
        //
        // The extraction is best-effort:
        // failure is logged and the columns
        // are left as null, which the Blade
        // view handles by falling through
        // to the empty string for the hero
        // gradient.
        if ($customColors === null && $oldCoverPath !== $track->cover_image_path) {
            $track->extractAndSaveCoverColors();
        }
    }

    /**
     * The artist's colors merged over the track's current ones.
     *
     * Returns null when the artist expressed NO opinion (no colors
     * at all) -- the caller then re-extracts them from the cover.
     * A color that is not a hex color is ignored (it keeps the
     * track's own value): the array arrives from the browser, so it
     * is untrusted input even though the form validated it.
     *
     * A track that has no colors of its own completes the artist's
     * pick with the BRAND palette -- so a single hand-picked
     * color still yields a complete, usable palette.
     *
     * @param  array<string, string>|null  $coverColors
     * @return array<string, string>|null
     */
    private function mergeCoverColors(Track $track, ?array $coverColors): ?array
    {
        if ($coverColors === null || $coverColors === []) {
            return null;
        }

        $current = $track->getAttribute('cover_colors');
        $current = is_array($current) ? $current : [];

        $merged = [];

        foreach (CoverColorExtractor::KEYS as $key) {
            $value = $coverColors[$key] ?? null;

            if (is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
                $merged[$key] = strtolower($value);

                continue;
            }

            $existing = $current[$key] ?? null;

            if (is_string($existing) && preg_match('/^#[0-9a-fA-F]{6}$/', $existing)) {
                $merged[$key] = strtolower($existing);

                continue;
            }

            $merged[$key] = CoverColorExtractor::DEFAULTS[$key];
        }

        return $merged;
    }
}
