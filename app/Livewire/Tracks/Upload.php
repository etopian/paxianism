<?php

declare(strict_types=1);

namespace App\Livewire\Tracks;

use App\Jobs\ProcessTrackAudio;
use App\Models\Track;
use App\Rules\SupportedAudioMime;
use App\Rules\SupportedImageMime;
use App\Support\Throttle;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use RuntimeException;

/**
 * Full-page upload form. Validates input, persists the audio + optional
 * cover to the public disk, creates a Track row, dispatches the background
 * processing job, and redirects to the track page.
 *
 * Validation rules are pulled from `config/media.php` so changing caps or
 * allowed MIMEs does not touch this class.
 */
#[Layout('layouts.app')]
#[Title('Upload')]
class Upload extends Component
{
    use WithFileUploads;

    /**
     * Temporary slots for the uploaded files. Livewire's WithFileUploads
     * trait stashes these in a temp directory and gives us an UploadedFile
     * handle that we can move into permanent storage via ->store().
     */
    public mixed $audio = null;

    public mixed $cover = null;

    public string $title = '';

    public string $description = '';

    public string $tags = '';

    public bool $isPublic = true;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $audioMaxKb = (int) ceil(((int) config('media.audio.max_bytes')) / 1024);
        $coverMaxKb = (int) ceil(((int) config('media.cover.max_bytes')) / 1024);

        return [
            'audio' => [
                'required',
                'file',
                'max:'.$audioMaxKb,
                new SupportedAudioMime,
            ],
            'cover' => [
                'nullable',
                'file',
                'max:'.$coverMaxKb,
                new SupportedImageMime,
            ],
            'title' => ['required', 'string', 'min:1', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'tags' => ['nullable', 'string', 'max:255'],
            'isPublic' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function validationAttributes(): array
    {
        return [
            'audio' => 'audio file',
            'cover' => 'cover image',
            'isPublic' => 'visibility',
        ];
    }

    public function save(): mixed
    {
        $validated = $this->validate();

        // Rate limit: 10 uploads an hour per user. Uploads are the
        // most expensive thing a user can trigger (a 50 MB write
        // plus an ffmpeg run), so they get the tightest budget.
        Throttle::hit('uploads:'.(int) Auth::id(), 10, 3600);

        // The audio goes on the PRIVATE `tracks` disk: it is never
        // served directly by the web server, only through
        // `AudioStreamController` (which 404s for a private track
        // viewed by a non-owner). The cover stays on the public
        // disk -- it is meant to be shown in feeds.
        $audioPath = $this->audio->store('audio', 'tracks');
        // `store()` returns a path even in pathological cases (disk
        // full, read-only filesystem, transient I/O error). Without
        // this verification, the DB row would point to nothing and
        // the track would be broken from the moment it's created.
        $this->verifyFilePersisted(
            $audioPath,
            (int) $this->audio->getSize(),
            'audio file',
            'tracks',
        );

        $coverPath = null;
        if ($this->cover !== null) {
            $coverPath = $this->cover->store('covers', 'public');
            $this->verifyFilePersisted(
                $coverPath,
                (int) $this->cover->getSize(),
                'cover image',
                'public',
            );
        }

        $tags = $this->normaliseTags($this->tags);

        $track = Track::create([
            'user_id' => Auth::id(),
            'title' => $this->title,
            'description' => $this->description !== '' ? $this->description : null,
            'audio_path' => $audioPath,
            'mime_type' => $this->audio->getMimeType(),
            'size_bytes' => $this->audio->getSize(),
            'cover_image_path' => $coverPath,
            'is_public' => $this->isPublic,
            'tags' => $tags,
        ]);

        // Extract the dominant / light / dark
        // colors from the cover image and save
        // them to the track row. The track page
        // hero gradient and the WaveSurfer
        // waveform's waveColor / progressColor
        // both read these columns directly
        // (server-rendered), so the gradient
        // appears immediately on first paint.
        //
        // This is a sync call -- the upload
        // component's user has already waited
        // for the file write + verify, and a
        // ~50-200 ms color extraction is in the
        // same order of magnitude. The extraction
        // is best-effort (failure is logged and
        // the track row is left with null color
        // columns, which the Blade view's :style
        // binding handles by falling through to
        // the empty string).
        $track->extractAndSaveCoverColors();

        ProcessTrackAudio::dispatch($track->id);

        return redirect()->route('tracks.show', [
            'user' => $track->user->username,
            'track' => $track->slug,
        ]);
    }

    /**
     * Verify that a just-stored file actually exists on disk with the
     * expected size. `store()` returns a path, but the write can
     * silently fail in edge cases (quota, perms, SAPI-level rejection
     * that Livewire didn't surface). If the file is missing or has the
     * wrong size, we throw a clear error so the upload fails loudly
     * instead of creating a track row that points to nothing.
     *
     * Throwing here means `Track::create()` never runs, so the user
     * gets a visible error and the DB is left consistent.
     *
     * On a size mismatch we proactively delete the partial file so it
     * can't masquerade as a valid upload later.
     *
     * @throws RuntimeException
     */
    public function verifyFilePersisted(string $path, int $expectedSize, string $label, string $disk): void
    {
        $storage = Storage::disk($disk);

        if (! $storage->exists($path)) {
            throw new RuntimeException(sprintf(
                'The %s could not be saved to disk (expected at "%s"). '
                .'This is usually a disk permission or quota issue. '
                .'Please check storage/logs/laravel.log and try again.',
                $label,
                $path,
            ));
        }

        $actualSize = $storage->size($path);
        if ($actualSize !== $expectedSize) {
            $storage->delete($path);

            throw new RuntimeException(sprintf(
                'The %s saved to "%s" is %d bytes, but the upload was %d bytes. '
                .'The file is corrupt; the partial upload has been removed. Please try again.',
                $label,
                $path,
                (int) $actualSize,
                $expectedSize,
            ));
        }
    }

    /**
     * Parse a comma-separated tag string into a deduplicated, trimmed array.
     *
     * @return array<int, string>
     */
    private function normaliseTags(string $raw): array
    {
        if ($raw === '') {
            return [];
        }

        $parts = array_map(
            static fn (string $tag): string => trim($tag),
            explode(',', $raw),
        );

        $parts = array_filter($parts, static fn (string $tag): bool => $tag !== '');

        return array_values(array_unique($parts));
    }

    public function render(): View
    {
        return view('livewire.tracks.upload');
    }

    /**
     * Livewire's default implementation translates any upload failure
     * (PHP rejected the file at the SAPI level, the temp upload
     * validator failed on MIME/size, etc.) into the unhelpful message
     * "The audio failed to upload." We override it to read the actual
     * validator output so the user sees something they can act on.
     */
    public function _uploadErrored(string $name, ?string $errorsInJson, bool $isMultiple): void
    {
        $this->dispatch('upload:errored', name: $name)->self();

        $messages = [];
        if (is_string($errorsInJson) && $errorsInJson !== '') {
            $decoded = json_decode($errorsInJson, true);
            if (is_array($decoded) && isset($decoded['errors']) && is_array($decoded['errors'])) {
                $messages = array_values(collect($decoded['errors'])
                    ->map(fn (array $bucket): string => $bucket[0] ?? '')
                    ->filter(static fn (string $msg): bool => $msg !== '')
                    ->all());
            }
        }

        $label = $name === 'audio' ? 'audio file' : ($name === 'cover' ? 'cover image' : $name);
        $attribute = __($label);

        // Decide which message to show. PHP itself rejects an
        // over-sized file at the SAPI level (no validator error),
        // Livewire's temp-upload validator rejects with a `max:`
        // kilobytes message, and anything else (mime, etc.) we
        // pass through verbatim.
        $message = $this->uploadErrorMessage($name, $attribute, $messages);

        throw ValidationException::withMessages([$name => $message]);
    }

    /**
     * Translate an upload failure into something the user can act on.
     *
     * @param  array<int, string>  $messages
     */
    private function uploadErrorMessage(string $name, string $attribute, array $messages): string
    {
        if ($messages === []) {
            // PHP dropped the file at the SAPI level — almost always
            // upload_max_filesize or post_max_size. We have no
            // validator message to show, so we tell the user what to
            // check.
            return sprintf(
                'The %s could not be uploaded. This is usually caused by PHP\'s upload_max_filesize or post_max_size being too low in php.ini.',
                $attribute,
            );
        }

        $joined = strtolower(implode(' ', $messages));

        if (str_contains($joined, 'kilobytes') || str_contains($joined, ' kb')) {
            return sprintf(
                'The %s is too large for the server\'s temporary upload limit. Check php.ini for upload_max_filesize and post_max_size, or lower the cap in config/media.php.',
                $attribute,
            );
        }

        return $messages[0] ?? sprintf('The %s failed to upload.', $attribute);
    }
}
