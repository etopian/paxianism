<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Livewire\Tracks\Upload as UploadComponent;
use App\Models\Track;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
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
     * @param  array{title:string,description:?string,lyrics:?string,tags:array<int,string>,slug:string,is_public:bool,is_downloadable:bool}  $data
     */
    public function update(
        Track $track,
        array $data,
        ?UploadedFile $cover = null,
        bool $removeCover = false,
    ): void {
        $user = Auth::user();

        if ($user === null) {
            throw new AuthorizationException('Authentication required.');
        }

        if ($user->cannot('update', $track)) {
            throw new AuthorizationException('You can only edit your own tracks.');
        }

        $oldCoverPath = $track->cover_image_path;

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

        if ($removeCover) {
            $track->cover_image_path = null;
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
        }

        $track->save();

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
        if ($oldCoverPath !== $track->cover_image_path) {
            $track->extractAndSaveCoverColors();
        }
    }
}
