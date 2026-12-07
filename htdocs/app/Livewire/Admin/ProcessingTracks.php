<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Concerns\RequiresAdminAccess;
use App\Models\Track;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The "processing tracks" page of the admin panel.
 *
 * A track row is created the moment the upload finishes; the
 * `ProcessTrackAudio` job fills in the duration and the waveform
 * once ffmpeg has read the audio. Until then the track is hidden
 * from every feed (the `processed` global scope), so this page is
 * the diagnostic view for the uploads that are stuck.
 *
 * It answers the questions an administrator actually has:
 *
 *  - how many uploads are waiting, and for how long,
 *  - is the audio file still on disk (a missing file is the usual
 *    cause: the upload was rolled back, or the file was removed),
 *  - did the job FAIL, and with what error (the `failed_jobs`
 *    table holds the exception message),
 *  - what did the artist upload (size, MIME type).
 *
 * The page is read-only on purpose: the retry lives on the track's
 * own page, where the owner can press it.
 *
 * @property-read LengthAwarePaginator<int, Track> $tracks
 * @property-read Collection<int, array{id: int, track_id: int, message: string, failed_at: mixed}> $failures
 * @property-read array<int, bool> $queued
 * @property-read array<int, bool> $audioOnDisk
 */
#[Layout('layouts.admin')]
#[Title('Processing tracks')]
class ProcessingTracks extends Component
{
    use RequiresAdminAccess;

    /**
     * The panel is gated by the route (`EnsureUserCanAccessAdmin`),
     * but a Livewire component does not re-run the route's
     * middleware on every update -- so the component asks for the
     * `view-admin` gate itself.
     */
    public function mount(): void
    {
        $this->guardAdminAccess();
    }

    use WithPagination;

    private const PER_PAGE = 25;

    /**
     * Every track whose waveform is not ready yet, newest first.
     *
     * `Track::processing()` drops the `processed` global scope (that
     * scope is what hides them everywhere else) and keeps the ones
     * without a waveform.
     *
     * @return LengthAwarePaginator<int, Track>
     */
    #[Computed]
    public function tracks(): LengthAwarePaginator
    {
        return Track::processing()
            ->with('persona:id,name,slug,avatar_path,type')
            ->latest('created_at')
            ->paginate(self::PER_PAGE);
    }

    /**
     * The failed background jobs, keyed by the track they were
     * processing.
     *
     * The `failed_jobs` table holds the serialized job in its
     * `payload` column -- the track id is in there as
     * `"trackId":123`. It is read with a regular expression rather
     * than by unserializing the payload (unserializing a stored
     * payload is a needless risk).
     *
     * @return Collection<int, array{id: int, track_id: int, message: string, failed_at: mixed}>
     */
    #[Computed]
    public function failures(): Collection
    {
        if (! Schema::hasTable('failed_jobs')) {
            return new Collection;
        }

        return DB::table('failed_jobs')
            ->select(['id', 'payload', 'exception', 'failed_at'])
            ->orderByDesc('failed_at')
            ->get()
            ->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'track_id' => preg_match('/"trackId":(\d+)/', (string) $row->payload, $matches)
                    ? (int) $matches[1]
                    : null,
                // The exception column holds the message followed by
                // the stack trace -- only the message is useful here.
                'message' => Str::before((string) $row->exception, "\n"),
                'failed_at' => $row->failed_at,
            ])
            ->filter(fn (array $failure): bool => $failure['track_id'] !== null)
            ->keyBy('track_id');
    }

    /**
     * The track ids whose processing job is still sitting in the
     * queue.
     *
     * The `jobs` table holds the serialized job; the track id is in
     * the payload as `"trackId":123`.
     *
     * @return array<int, bool>
     */
    #[Computed]
    public function queued(): array
    {
        if (! Schema::hasTable('jobs')) {
            return [];
        }

        $queued = [];

        foreach (DB::table('jobs')->pluck('payload') as $payload) {
            if (preg_match('/"trackId":(\d+)/', (string) $payload, $matches)) {
                $queued[(int) $matches[1]] = true;
            }
        }

        return $queued;
    }

    /**
     * Whether the track's audio file is still on disk, keyed by the
     * track id.
     *
     * The audio lives on the private `tracks` disk; tracks uploaded
     * before the move still live on the public disk until
     * `tracks:migrate-audio-to-private` has been run.
     *
     * @return array<int, bool>
     */
    #[Computed]
    public function audioOnDisk(): array
    {
        $audioDisk = Storage::disk('tracks');
        $publicDisk = Storage::disk('public');

        $result = [];

        foreach ($this->tracks as $track) {
            $result[(int) $track->id] = $audioDisk->exists($track->audio_path)
                || $publicDisk->exists($track->audio_path);
        }

        return $result;
    }

    /**
     * How many tracks are waiting, and how many of them already
     * failed.
     *
     * @return array{waiting: int, failed: int}
     */
    public function summary(): array
    {
        $waiting = Track::processing()->count();

        return [
            'waiting' => $waiting,
            'failed' => $this->failures()->count(),
        ];
    }

    public function render(): View
    {
        return view('livewire.admin.processing-tracks', [
            'tracks' => $this->tracks,
            'failures' => $this->failures(),
            'queued' => $this->queued(),
            'audioOnDisk' => $this->audioOnDisk(),
            'summary' => $this->summary(),
        ]);
    }
}
