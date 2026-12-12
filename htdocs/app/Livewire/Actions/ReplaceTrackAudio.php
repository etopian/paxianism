<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Jobs\ProcessTrackAudio;
use App\Livewire\Tracks\Upload as UploadComponent;
use App\Models\Genre;
use App\Models\Track;
use App\Support\AudioMetadata;
use App\Support\CoverThumbs;
use App\Support\StorageQuota;
use App\Support\Throttle;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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
     * @param  bool  $useMetadata  whether the file's own metadata
     *                             (its ID3 tags and its embedded
     *                             cover) may fill the track's fields
     *                             -- the title, the main artists,
     *                             the genre and the cover image.
     *
     * @throws AuthorizationException when the caller may not do this.
     * @throws ValidationException when the account has no room left for the recording.
     */
    public function replace(Track $track, UploadedFile $audio, bool $useMetadata = false): void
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

        // The file's own metadata is read BEFORE the file is stored:
        // the reader needs a readable path, and the picked file
        // still has one here (the store COPIES it to the `tracks`
        // disk).
        $metadata = $useMetadata ? AudioMetadata::read($audio->getRealPath()) : null;

        // The audio lives on the PRIVATE `tracks` disk, under the
        // track's OWN stream key: `audio/<key>/audio.<ext>`. The key
        // does NOT rotate (the artist is replacing the recording, not
        // narrowing the audience -- every minted URL keeps working,
        // it now serves the new bytes). The deterministic path is what
        // lets the nginx `secure_link` location hand the file over
        // without php-fpm in the delivery path.
        $streamKey = (string) $track->stream_key;
        if ($streamKey === '') {
            // A row that predates the column (the migration backfilled
            // it, but belt and braces): mint one. `rotateStreamKey` is
            // a quiet write and the variable below is what actually
            // names the file.
            $track->rotateStreamKey();
            $streamKey = (string) $track->stream_key;
        }
        $newAudioPath = $audio->storeAs(
            'audio/'.$streamKey,
            'audio.'.Track::extensionForMime((string) $audio->getMimeType()),
            'tracks',
        );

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

        // The file's own metadata (its ID3 tags and its embedded
        // cover) may fill the track's fields -- see
        // `applyFileMetadata()`.
        if ($metadata !== null) {
            $this->applyFileMetadata($track, $metadata);
        }

        // Re-probe the duration and rebuild the waveform. The job
        // is idempotent: it overwrites the peaks JSON and re-probes
        // the duration on every run.
        ProcessTrackAudio::dispatch($track->id);
    }

    /**
     * Apply the NEW FILE's metadata to the track.
     *
     * The file knows more than the browser sent: an MP3 carries
     * its title, its artist, its genre and usually an EMBEDDED
     * COVER (the album art). The artist asked for a checkbox on the
     * "replace the audio" modal to use that metadata -- so the
     * replaced recording can fix the track's fields too.
     *
     * What is applied:
     *   - the TITLE (the ID3 title; the track's own title is kept
     *     when the file has none);
     *   - the MAIN ARTISTS (the ID3 artist);
     *   - the GENRE (the ID3 genre, matched against the catalogue);
     *   - the DESCRIPTION (only when the track has none -- a
     *     hand-written description is never overwritten by a file's
     *     comment);
     *   - the COVER IMAGE (the embedded artwork replaces the
     *     track's cover, with its thumbnail and its extracted
     *     colors).
     *
     * The metadata is read from the picked file BEFORE it is
     * stored (see the caller).
     *
     * A file without tags (or without an embedded cover) simply
     * changes nothing: every step is optional.
     */
    private function applyFileMetadata(Track $track, AudioMetadata $metadata): void
    {
        if ($metadata->title !== null) {
            $track->title = mb_substr($metadata->title, 0, 255);
        }

        if ($metadata->artist !== null) {
            $track->artists = [$metadata->artist];
        }

        if ($metadata->genre !== null) {
            $genre = Genre::query()
                ->whereRaw('lower(name) = ?', [mb_strtolower($metadata->genre)])
                ->first();

            if ($genre !== null) {
                $track->primary_genre_id = $genre->id;

                // The pivot mirrors the primary genre, so "tracks
                // in this genre" is a plain join.
                $track->genres()->sync([$genre->id]);
            }
        }

        // A description is prose, not a tag: it is only filled when
        // the track has none.
        if ($metadata->comment !== null && ($track->description === null || $track->description === '')) {
            $track->description = mb_substr($metadata->comment, 0, 5000);
        }

        // The fields are persisted HERE: a file without embedded
        // artwork still carries its title, its artist and its genre
        // (the cover is the only optional part).
        $track->save();

        $this->applyEmbeddedCover($track, $metadata);
    }

    /**
     * The artwork EMBEDDED in the new file becomes the track's
     * cover.
     *
     * The old cover (and its thumbnail) are deleted only after the
     * row points at the new one -- the same order the rest of the
     * action uses: a crash in between leaves an orphan file (which
     * `tracks:check-audio` reports), never a track without a cover.
     */
    private function applyEmbeddedCover(Track $track, AudioMetadata $metadata): void
    {
        if ($metadata->artworkBytes === null) {
            return;
        }

        $allowedMimes = (array) config('media.cover.mimes', ['image/jpeg', 'image/png']);
        $mime = $metadata->artworkMime;

        if ($mime === null || ! in_array($mime, $allowedMimes, true)) {
            return;
        }

        $maxBytes = (int) config('media.cover.max_bytes');

        if ($maxBytes > 0 && strlen($metadata->artworkBytes) > $maxBytes) {
            return;
        }

        $disk = Storage::disk('public');
        $path = 'covers/'.Str::random(40).'.'.($mime === 'image/png' ? 'png' : 'jpg');

        $disk->put($path, $metadata->artworkBytes);

        $oldCoverPath = $track->cover_image_path;

        $track->forceFill([
            'cover_image_path' => $path,
            // The feed-size thumbnail for the card artwork and the
            // large variant for the cover lightbox.
            'cover_thumb_path' => CoverThumbs::generate($path),
            'cover_large_path' => CoverThumbs::generateLarge($path),
        ])->save();

        // The colors the card's gradient is built from follow the
        // cover.
        $track->extractAndSaveCoverColors();

        // The OLD cover and its thumbnail are gone now.
        if ($oldCoverPath !== null && $oldCoverPath !== '' && $oldCoverPath !== $path) {
            if ($disk->exists($oldCoverPath)) {
                $disk->delete($oldCoverPath);
            }

            CoverThumbs::deleteForCover($oldCoverPath);
        }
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
