<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Track;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

/**
 * The per-account audio storage quota.
 *
 * The limit is measured in SECONDS OF AUDIO -- the sum of the
 * durations of the account's tracks -- because that is the unit
 * the product promise is made in ("3 hours of audio"). The default
 * is three hours (`StorageQuota::DEFAULT_LIMIT_SECONDS`); an
 * administrator can change it per account from the admin panel
 * (`/admin/users` -> "Edit the account").
 *
 * A limit of `0` means UNLIMITED (not "no audio at all"): an
 * administrator who types 0 in the field means "no limit", and
 * that is the safer reading of a zero.
 *
 * Two numbers come out of the account:
 *
 *  - the USED seconds (the sum of the durations of the tracks
 *    whose waveform is ready) -- this is what the header shows;
 *  - the PENDING seconds (the tracks that are still being
 *    processed, whose duration is not known yet but whose file IS
 *    on the disk, so it can be measured with `ffprobe`).
 *
 * The upload guard adds the two together, so an account cannot
 * slip past its limit by uploading several long recordings before
 * the first background job has run.
 */
class StorageQuota
{
    /** The default limit: three hours of audio. */
    public const DEFAULT_LIMIT_SECONDS = 10800;

    /**
     * The limit of the account, in seconds. `0` means unlimited.
     *
     * A NULL limit (an account that was never given one -- Eloquent
     * does not read the column default back after an INSERT) falls
     * back to the default allowance.
     */
    public function limitSeconds(User $user): int
    {
        $limit = $user->storage_limit_seconds;

        if ($limit === null) {
            return self::DEFAULT_LIMIT_SECONDS;
        }

        return max(0, (int) $limit);
    }

    /**
     * Whether the account has no limit at all.
     */
    public function isUnlimited(User $user): bool
    {
        return $this->limitSeconds($user) === 0;
    }

    /**
     * The audio the ACCOUNT has already uploaded, in seconds.
     *
     * Tracks belong to PERSONAS (that is who published them), but
     * the storage allowance is promised to the ACCOUNT -- so the
     * measure is the internal `tracks.uploaded_by` provenance
     * column, never the public persona. Rows with a NULL
     * `uploaded_by` (migrated before the column existed and
     * attributed by the persona's creator) are covered through
     * the personas the account manages.
     *
     * One SUM (the `uploaded_by` index covers it). The
     * `processed` scope is dropped: a track that is still being
     * processed has no duration yet, and it must not hide the
     * tracks that ARE ready.
     */
    public function usedSeconds(User $user): int
    {
        $milliseconds = (int) $this->accountTracks($user)
            ->sum('duration_ms');

        return intdiv($milliseconds, 1000);
    }

    /**
     * The tracks the account occupies storage with.
     *
     * @return Builder<Track>
     */
    private function accountTracks(User $user): Builder
    {
        return Track::withoutGlobalScope('processed')->withoutGlobalScope('persona_not_blocked')
            ->where(function ($query) use ($user): void {
                $query->where('uploaded_by', $user->id)
                    ->orWhere(function ($fallback) use ($user): void {
                        // Legacy rows without provenance: the
                        // audio of the personas the account
                        // manages counts as its occupancy.
                        $fallback->whereNull('uploaded_by')
                            ->whereIn('persona_id', function ($inner) use ($user): void {
                                $inner->select('persona_id')
                                    ->from('persona_members')
                                    ->where('user_id', $user->id);
                            });
                    });
            });
    }

    /**
     * How much room is left, in seconds. Never negative.
     *
     * An unlimited account has all the room there is.
     */
    public function remainingSeconds(User $user): int
    {
        if ($this->isUnlimited($user)) {
            return PHP_INT_MAX;
        }

        return max(0, $this->limitSeconds($user) - $this->usedSeconds($user));
    }

    /**
     * The audio of the tracks that are still being processed.
     *
     * Their duration is not known yet (the background job fills it
     * in), but their FILE is on the disk already -- so it can be
     * measured. Without this the account could upload several long
     * recordings in a row and go over its limit before the first
     * job has run.
     */
    public function pendingSeconds(User $user): int
    {
        $seconds = 0;

        $tracks = $this->accountTracks($user)
            ->whereNull('duration_ms')
            ->get(['id', 'audio_path']);

        foreach ($tracks as $track) {
            $seconds += $this->trackSeconds($track);
        }

        return $seconds;
    }

    /**
     * The audio the account occupies in total: the tracks that are
     * ready plus the ones that are still being processed.
     */
    public function occupiedSeconds(User $user): int
    {
        return $this->usedSeconds($user) + $this->pendingSeconds($user);
    }

    /**
     * The audio a single track occupies, in seconds.
     *
     * The duration the track carries wins; when it has none (the
     * track is still being processed, or its processing failed) the
     * file is measured with `ffprobe`. A track whose file is gone
     * occupies nothing.
     */
    public function trackSeconds(Track $track): int
    {
        if ($track->duration_ms !== null) {
            return intdiv((int) $track->duration_ms, 1000);
        }

        $path = $this->absoluteAudioPath($track->audio_path);

        if ($path === null) {
            return 0;
        }

        $durationMs = AudioProbe::durationMs($path);

        return $durationMs === null ? 0 : intdiv($durationMs, 1000);
    }

    /**
     * Whether the account would go over its limit.
     *
     * @param  int  $incomingSeconds  The duration of the file that is about to be stored.
     * @param  int  $replacedSeconds  The duration of the track that is being REPLACED
     *                                (its room is freed up).
     */
    public function exceeded(User $user, int $incomingSeconds = 0, int $replacedSeconds = 0): bool
    {
        if ($this->isUnlimited($user)) {
            return false;
        }

        $used = max(0, $this->occupiedSeconds($user) - $replacedSeconds);

        return ($used + max(0, $incomingSeconds)) > $this->limitSeconds($user);
    }

    /**
     * Why the recording cannot be stored, or null when it fits.
     *
     * The duration of the incoming file is measured with `ffprobe`
     * (`AudioProbe`) -- it is the only way to know how long the
     * recording is BEFORE it is stored, and the limit is about the
     * length of the audio, not about the size of the file.
     *
     * When the duration cannot be read (no ffprobe, a file that is
     * not audio) the upload is NOT blocked: we do not refuse a
     * file over a number we do not have.
     *
     * @param  int  $replacedSeconds  The duration of the track that is being replaced.
     */
    public function uploadBlockReason(User $user, string $absolutePath, int $replacedSeconds = 0): ?string
    {
        $durationMs = AudioProbe::durationMs($absolutePath);

        if ($durationMs === null) {
            return null;
        }

        $incoming = intdiv($durationMs, 1000);

        if (! $this->exceeded($user, $incoming, $replacedSeconds)) {
            return null;
        }

        return __('Your storage limit is full: your account can hold :limit of audio, and this recording is :length long. Delete a track, or ask an administrator to raise your limit.', [
            'limit' => $this->limitLabel($user),
            'length' => self::durationLabel($incoming),
        ]);
    }

    /**
     * The usage as a human-readable string ("1 h 05 min", "12 min").
     */
    public function usedLabel(User $user): string
    {
        return self::durationLabel($this->usedSeconds($user));
    }

    /**
     * The limit as a human-readable string ("3 h", "Unlimited").
     */
    public function limitLabel(User $user): string
    {
        if ($this->isUnlimited($user)) {
            return __('Unlimited');
        }

        return self::durationLabel($this->limitSeconds($user));
    }

    /**
     * A duration in seconds as a human-readable string.
     *
     * "45 min", "3 h", "1 h 05 min", "2 h 30 min". A duration under
     * a minute is shown in seconds.
     */
    public static function durationLabel(int $seconds): string
    {
        $seconds = max(0, $seconds);

        if ($seconds < 60) {
            return __(':count sec', ['count' => $seconds]);
        }

        $minutes = intdiv($seconds, 60);
        $hours = intdiv($minutes, 60);
        $minutes = $minutes % 60;

        if ($hours === 0) {
            return __(':count min', ['count' => $minutes]);
        }

        if ($minutes === 0) {
            return __(':count h', ['count' => $hours]);
        }

        return __(':hours h :minutes min', [
            'hours' => $hours,
            'minutes' => str_pad((string) $minutes, 2, '0', STR_PAD_LEFT),
        ]);
    }

    /**
     * The absolute path of a stored audio file.
     *
     * The audio lives on the PRIVATE `tracks` disk; the `public`
     * disk is the fallback for the tracks that were uploaded before
     * the audio moved off it (`tracks:migrate-audio-to-private`).
     */
    private function absoluteAudioPath(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        foreach (['tracks', 'public'] as $disk) {
            $absolute = Storage::disk($disk)->path($path);

            if (is_file($absolute)) {
                return $absolute;
            }
        }

        return null;
    }
}
