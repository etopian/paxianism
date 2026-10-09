<?php

declare(strict_types=1);

namespace App\Livewire\Tracks;

use App\Jobs\ProcessTrackAudio;
use App\Models\Track;
use App\Rules\SupportedAudioMime;
use App\Rules\SupportedImageMime;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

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

        $audioPath = $this->audio->store('audio', 'public');

        $coverPath = null;
        if ($this->cover !== null) {
            $coverPath = $this->cover->store('covers', 'public');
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

        ProcessTrackAudio::dispatch($track->id);

        return redirect()->route('tracks.show', ['track' => $track->slug]);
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
