<?php

declare(strict_types=1);

namespace App\Livewire\Tracks;

use App\Jobs\ProcessTrackAudio;
use App\Models\Track;
use App\Rules\SupportedAudioMime;
use App\Rules\SupportedImageMime;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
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
}
