<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Models\Track;
use App\Support\CoverThumbs;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * Delete a track. Authorization is delegated to `TrackPolicy@delete`,
 * so only the owner can invoke this action.
 *
 * The audio file and the waveform peaks JSON are removed from the
 * PRIVATE `tracks` disk after the DB row is gone (the cover image
 * lives on the public disk and is removed from there).
 */
class DeleteTrack
{
    public function delete(Track $track): void
    {
        $user = Auth::user();

        if ($user === null) {
            throw new AuthorizationException('Authentication required.');
        }

        if ($user->cannot('delete', $track)) {
            throw new AuthorizationException('You can only delete your own tracks.');
        }

        // Capture paths before the row is gone so we can clean storage.
        $audioPath = $track->audio_path;
        $coverPath = $track->cover_image_path;
        $peaksPath = $track->waveform_path;

        $track->delete();

        // The audio + peaks live on the private `tracks` disk, the
        // cover on the public one. The public disk is also checked
        // for the audio + peaks: tracks uploaded before the move
        // still have their files there until
        // `tracks:migrate-audio-to-private` has been run.
        foreach (array_filter([$audioPath, $peaksPath]) as $path) {
            foreach (['tracks', 'public'] as $diskName) {
                $disk = Storage::disk($diskName);

                if ($disk->exists($path)) {
                    $disk->delete($path);
                }
            }
        }

        if ($coverPath !== null && $coverPath !== '') {
            $publicDisk = Storage::disk('public');

            if ($publicDisk->exists($coverPath)) {
                $publicDisk->delete($coverPath);
            }

            // The thumbnail is derived from the cover path (same
            // basename, one directory deeper -- see `CoverThumbs`),
            // so it goes away with the cover it was made from.
            CoverThumbs::deleteForCover($coverPath);
        }
    }
}
