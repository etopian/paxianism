<?php

declare(strict_types=1);

namespace App\Livewire\Services;

use App\Models\Persona;
use App\Models\Service;
use App\Rules\SupportedImageMime;
use App\Support\ActingPersona;
use App\Support\Throttle;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Features\SupportFileUploads\WithFileUploads;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * The service editor -- the form a
 * persona's managers use to post a
 * service ("mixing & mastering",
 * "session guitar", ...).
 *
 * The BODY is written in the Tiptap
 * rich-text editor (the user asked for
 * it explicitly). Tiptap runs client
 * side (`resources/js/service-editor.js`,
 * mounted as the `serviceEditor` Alpine
 * scope on a `wire:ignore` host) and
 * keeps its document synced into this
 * component's `bodyHtml` property; the
 * model's `saving` hook sanitizes the
 * HTML with `App\Support\HtmlSanitizer`
 * before it is stored, so the editor is
 * a convenience, never a security
 * boundary.
 *
 * The "Image" toolbar button opens the MEDIA MANAGER: a Flux
 * modal backed by `spatie/laravel-medialibrary`. Uploads land in
 * the ACTING PERSONA's media collection (the files live on the
 * public disk -- they are embedded in public pages), the grid
 * lists what the persona already has, and picking one hands its
 * URL back to the editor, which inserts the `<img>` after the
 * selection. The library belongs to the persona, so every
 * service the persona publishes reuses the same images.
 *
 * Layout: `layouts.landing` -- the
 * create form requires auth (the route
 * gates that), the edit form requires
 * ownership (`ServicePolicy::update`,
 * re-checked in `mount()`).
 *
 * @property-read array<int, array{id: int, url: string, name: string, size: string}> $mediaItems
 */
#[Layout('layouts.landing')]
class Editor extends Component
{
    use WithFileUploads;

    #[Locked]
    public ?Service $service = null;

    public string $title = '';

    public string $summary = '';

    public string $location = '';

    public string $bodyHtml = '';

    public bool $isPublic = true;

    /**
     * Whether the MEDIA MANAGER modal is
     * open. The editor image button (and
     * the modal itself, through
     * `wire:model`) drive this flag.
     */
    public bool $showMedia = false;

    /**
     * The image picked in the media
     * manager's upload field. Livewire's
     * upload hook
     * (`updatedMediaFile()`) adds it to
     * the acting persona's media
     * collection.
     *
     * @var TemporaryUploadedFile|null
     */
    public $mediaFile = null;

    public function mount(?Service $service = null): void
    {
        if ($service !== null) {
            // The route gates `auth`; the
            // EDIT case needs the ownership
            // rule too. The rule lives in the
            // policy (`ServicePolicy::update`).
            $user = Auth::user();
            if ($user === null || ! Gate::forUser($user)->allows('update', $service)) {
                abort(403, 'You can only edit your own services.');
            }

            $this->service = $service;
            $this->title = $service->title;
            $this->summary = (string) $service->summary;
            $this->location = (string) $service->location;
            $this->bodyHtml = (string) $service->body_html;
            $this->isPublic = (bool) $service->is_public;
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:1', 'max:255'],
            'summary' => ['nullable', 'string', 'max:500'],
            // "Remote", "Berlin", "Studio in Lisbon" -- free text.
            'location' => ['nullable', 'string', 'max:100'],
            // The editor document travels as
            // HTML. The size cap is a DOS
            // guard, not a security boundary:
            // the content is sanitized on
            // save, in the model.
            'bodyHtml' => ['nullable', 'string', 'max:50000'],
            'isPublic' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function validationAttributes(): array
    {
        return [
            'title' => 'title',
            'summary' => 'summary',
            'location' => 'location',
            'bodyHtml' => 'body',
            'isPublic' => 'visibility',
        ];
    }

    public function save(): void
    {
        $user = Auth::user();
        if ($user === null) {
            abort(401, 'Authentication required.');
        }

        $validated = $this->validate();

        $isNew = $this->service === null;
        $service = $this->service ?? new Service;

        // A service is authored by the
        // persona the account is ACTING as
        // -- the same rule the articles
        // follow.
        $persona = ActingPersona::require('service', 'You need an active persona to post a service.');

        if (! $isNew) {
            // The rule lives in the policy
            // (`ServicePolicy::update`) --
            // re-checked on the server; the
            // mount-time check does not cover
            // a hand-crafted Livewire call.
            if (! Gate::forUser($user)->allows('update', $service)) {
                abort(403, 'You can only edit your own services.');
            }
        }

        $service->fill([
            'persona_id' => $persona->id,
            'title' => $validated['title'],
            'summary' => $validated['summary'] !== null && $validated['summary'] !== ''
                ? $validated['summary']
                : null,
            'location' => $validated['location'] !== null && $validated['location'] !== ''
                ? $validated['location']
                : null,
            'body_html' => $validated['bodyHtml'] !== null && $validated['bodyHtml'] !== ''
                ? $validated['bodyHtml']
                : null,
            'is_public' => (bool) $validated['isPublic'],
        ]);

        $service->save();

        $this->service = $service->fresh();

        $this->redirectRoute('services.show', [
            'persona' => $service->persona->slug,
            'service' => $service->slug,
        ]);
    }

    /**
     * Open the MEDIA MANAGER. Called by the
     * editor image button (the Alpine scope
     * saved the selection first).
     */
    public function openMediaManager(): void
    {
        $this->showMedia = true;
    }

    /**
     * The acting persona's media library, newest
     * first -- the rows of the media manager
     * grid. Computed so every re-render after an
     * upload or a delete shows the current
     * library without extra plumbing.
     *
     * The read goes through the `media()` RELATION
     * QUERY (never the eager-loaded relation): the
     * upload ran in THIS same request, and a
     * relation that was loaded earlier in the
     * request would answer with a stale, empty
     * list -- the fresh upload would be invisible
     * until the next round trip.
     *
     * @return array<int, array{id: int, url: string, name: string, size: string}>
     */
    #[Computed]
    public function mediaItems(): array
    {
        $persona = ActingPersona::current();

        if ($persona === null) {
            return [];
        }

        return $persona->media()
            ->where('collection_name', Persona::MEDIA_COLLECTION)
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (Media $media): array => [
                'id' => (int) $media->id,
                'url' => $media->getUrl(),
                'name' => $media->file_name,
                'size' => $media->human_readable_size,
            ])
            ->all();
    }

    /**
     * Add the picked image to the ACTING
     * PERSONA's media library.
     *
     * Livewire calls this hook when the
     * `mediaFile` property changes (the upload
     * input is bound with `wire:model`). The
     * MIME type is the server-detected one
     * (`SupportedImageMime`), never the file
     * name; the refused file is dropped from
     * the property so the hook does not re-run.
     *
     * @throws ValidationException
     */
    public function updatedMediaFile(): void
    {
        if ($this->mediaFile === null) {
            return;
        }

        $user = Auth::user();
        if ($user === null) {
            abort(401, 'Authentication required.');
        }

        $maxKb = (int) ceil(((int) config('media.cover.max_bytes')) / 1024);

        try {
            $this->validate([
                'mediaFile' => ['required', 'file', 'max:'.$maxKb, new SupportedImageMime],
            ]);
        } catch (ValidationException $e) {
            // Drop the refused file: leaving it on
            // the property would make every later
            // update re-run this hook.
            $this->reset('mediaFile');

            throw $e;
        }

        // A media upload WRITES, so it gets a
        // budget: 30 images per ten minutes per
        // account.
        Throttle::hit('media-uploads:'.(int) $user->id, 30, 600);

        // The library belongs to the persona the
        // account is ACTING as -- the same rule
        // the services follow.
        $persona = ActingPersona::require('mediaFile', 'You need an active persona to upload media.');

        $persona
            ->addMedia($this->mediaFile->getRealPath())
            ->usingFileName($this->mediaFile->getClientOriginalName())
            ->toMediaCollection(Persona::MEDIA_COLLECTION);

        // The temporary upload is not needed any
        // more -- resetting it also lets the same
        // file be picked again.
        $this->reset('mediaFile');
    }

    /**
     * The URL of ONE of the acting persona's
     * media files -- what the client inserts
     * into Tiptap.
     *
     * The id arrives from the browser, so the
     * lookup is SCOPED to the persona's own
     * collection: another persona's media id is
     * not an error, it is simply not ours to
     * hand out (the answer is null and nothing
     * is inserted).
     */
    public function mediaUrlFor(int $mediaId): ?string
    {
        $media = $this->ownMedia($mediaId);

        return $media === null ? null : $media->getUrl();
    }

    /**
     * Remove ONE media file from the acting
     * persona's library.
     *
     * The id arrives from the browser and the
     * lookup is scoped like `mediaUrlFor()`:
     * a foreign or stale id is a silent no-op,
     * like the app's other actions.
     */
    public function deleteMedia(int $mediaId): void
    {
        $media = $this->ownMedia($mediaId);

        $media?->delete();
    }

    /**
     * The acting persona's media row for the
     * given id, or null when the id is not one
     * of the persona's own.
     */
    private function ownMedia(int $mediaId): ?Media
    {
        $persona = ActingPersona::current();

        if ($persona === null) {
            return null;
        }

        // The relation QUERY (see `mediaItems()`): the
        // eager-loaded relation can be stale within a
        // request, and a deleted row must stay deleted.
        $media = $persona->media()
            ->where('collection_name', Persona::MEDIA_COLLECTION)
            ->where('id', $mediaId)
            ->first();

        return $media instanceof Media ? $media : null;
    }

    public function render(): View
    {
        return view('livewire.services.editor')
            ->title($this->service === null ? 'New service' : 'Edit service');
    }
}
