<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Models\Track;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * Delete a track. Authorization is delegated to `TrackPolicy@delete`,
 * so only the owner can invoke this action.
 *
 * The audio file and (if present) the cover image are removed from the
 * public disk after the DB row is gone. Waveform peaks JSON is removed
 * alongside the audio (same directory in our layout).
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

        $disk = Storage::disk('public');

        foreach (array_filter([$audioPath, $peaksPath, $coverPath]) as $path) {
            if ($disk->exists($path)) {
                $disk->delete($path);
            }
        }
    }
}
