<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Jobs\ProcessTrackAudio;
use App\Livewire\Tracks\Upload as UploadComponent;
use App\Models\Track;
use App\Support\StorageQuota;
use App\Support\Throttle;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Replace the audio file of a track you own.
 *
 * This is the "my upload never made it to the server" flow: the
 * track row exists (with its title, artwork, tags and comments),
 * but the audio file is not on disk -- the upload was rejected
 * before it was written, or the file was lost. The artist can
 * upload the recording again instead of deleting the track and
 * starting from scratch.
 *
 * The same action replaces a recording that IS there (a wrong
 * take, a truncated file): the point is that the rest of the
 * track -- its metadata, its comments, its likes, its place in
 * the playlists -- survives.
 *
 * Authorization is delegated to `TrackPolicy@replaceAudio`: the
 * caller has to be the OWNER and has to hold the
 * `reupload-tracks` permission (the `artist` role holds it).
 *
 * The order of the operations matters:
 *
 *  1. the new file is written FIRST and verified on disk, so a
 *     failed write never leaves the track pointing at nothing;
 *  2. the row is updated to point at the new file, and the
 *     waveform is dropped -- the peaks belong to the OLD file,
 *     so the track goes back into the "processing" state (the
 *     `processed` global scope hides it from the feeds until the
 *     new peaks are ready);
 *  3. ONLY THEN the old file and the old peaks are deleted. A
 *     crash between 2 and 3 leaves an orphan file (which
 *     `tracks:check-audio` reports), never a track without audio.
 */
class ReplaceTrackAudio
{
    /**
     * Replace the track's audio file.
     *
     * @throws AuthorizationException when the caller may not do this.
     * @throws ValidationException when the account has no room left for the recording.
     */
    public function replace(Track $track, UploadedFile $audio): void
    {
        $user = Auth::user();

        if ($user === null) {
            throw new AuthorizationException('Authentication required.');
        }

        if ($user->cannot('replaceAudio', $track)) {
            throw new AuthorizationException(
                'You can only replace the audio of your own tracks.'
            );
        }

        // Rate limit: a replacement is a full upload (a write plus
        // an ffmpeg run), so it gets the same hourly budget as an
        // upload -- but its own bucket, so replacing a file cannot
        // lock somebody out of publishing.
        Throttle::hit('reuploads:'.(int) $user->id, 10, 3600);

        // The account may only hold so much audio (see
        // `App\Support\StorageQuota`). The room of the track that is
        // being replaced is freed up, so a replacement is never
        // blocked by the track it replaces.
        $quota = new StorageQuota;
        $replacedSeconds = $quota->trackSeconds($track);
        $realPath = $audio->getRealPath();

        if (is_string($realPath)) {
            $reason = $quota->uploadBlockReason($user, $realPath, $replacedSeconds);

            if ($reason !== null) {
                throw ValidationException::withMessages(['audioFile' => $reason]);
            }
        }

        // The paths of the files we are about to replace. They are
        // captured BEFORE the row changes, because after the write
        // the row no longer knows them.
        $oldAudioPath = $track->audio_path;
        $oldPeaksPath = $track->waveform_path;

        // The audio lives on the PRIVATE `tracks` disk: it is never
        // served directly by the web server, only through
        // `AudioStreamController`.
        $newAudioPath = $audio->store('audio', 'tracks');

        if ($newAudioPath === false) {
            throw new RuntimeException(
                'The audio file could not be saved to disk. This is usually a disk permission '
                .'or quota issue. Please check storage/logs/laravel.log and try again.'
            );
        }

        // `store()` returns a path even in pathological cases (disk
        // full, read-only filesystem, transient I/O error). Without
        // this verification the row would point at nothing and the
        // track would be broken from the moment it is saved.
        (new UploadComponent)->verifyFilePersisted(
            $newAudioPath,
            (int) $audio->getSize(),
            'audio file',
            'tracks',
        );

        $track->forceFill([
            'audio_path' => $newAudioPath,
            'mime_type' => $audio->getMimeType(),
            'size_bytes' => (int) $audio->getSize(),
            // The waveform belongs to the OLD file. Dropping it
            // puts the track back into the "processing" state; the
            // job below rebuilds it.
            'waveform_path' => null,
            'duration_ms' => null,
        ])->save();

        // The old files are removed AFTER the row points at the new
        // one. The public disk is checked too: tracks uploaded
        // before the audio moved off it still have their file
        // there until `tracks:migrate-audio-to-private` has been
        // run.
        $this->deleteStoredFile($oldAudioPath);
        $this->deleteStoredFile($oldPeaksPath);

        // Re-probe the duration and rebuild the waveform. The job
        // is idempotent: it overwrites the peaks JSON and re-probes
        // the duration on every run.
        ProcessTrackAudio::dispatch($track->id);
    }

    /**
     * Delete a file from the `tracks` disk -- and from the `public`
     * disk, for the tracks that were uploaded before the audio
     * moved.
     *
     * The path always comes from the track's own row, so this can
     * only ever remove ONE file of ONE track.
     */
    private function deleteStoredFile(?string $path): void
    {
        if ($path === null || $path === '') {
            return;
        }

        foreach (['tracks', 'public'] as $diskName) {
            $disk = Storage::disk($diskName);

            if ($disk->exists($path)) {
                $disk->delete($path);
            }
        }
    }
}
