@props([
    // Livewire property name to upload the
    // cropped Blob to. The component must
    // have `use WithFileUploads` and a
    // matching public property.
    'property',

    // Aspect ratio for the crop viewport
    // (1 for square avatars, 6 for the
    // wide banner).
    'aspectRatio' => 1,

    // Max output width / height -- the
    // size the cropped image is resized to
    // before being uploaded. The server
    // is the source of truth on the final
    // size, but surfacing the same number
    // client-side keeps the user honest.
    'outputWidth' => 1024,
    'outputHeight' => 1024,

    // Slot name for the current image
    // (e.g. "Current banner" -- a small
    // preview + a "Remove" checkbox if
    // the parent wants one).
    'label',

    // data-test selector for the hidden
    // file input (preserved for the
    // existing profile-edit-form tests
    // that grep Blade for the binding).
    'dataTest' => null,
])

@php
    // Strip the leading `edit` from the
    // property name so `editAvatar` becomes
    // `profile-edit-avatar` and `editBanner`
    // becomes `profile-edit-banner`. The
    // existing settings-page tests pin
    // these exact data-test markers so the
    // end-to-end test suite can still find
    // the file inputs.
    $stripped = preg_replace('/^edit/i', '', $property);
    $dataTest = $dataTest ?? 'profile-edit-'.strtolower($stripped);
    $cropperTest = $dataTest.'-cropper';
@endphp

{{-- The cropper is mounted on the
     profile edit modal. The Alpine
     factory lives in
     resources/js/player/image-cropper.js.

     State machine:
       - idle (no file selected): the
         visible button shows "Choose
         file"; the canvas is hidden
       - editing (file selected, the
         user is dragging / zooming):
         the canvas is visible, the
         save / cancel buttons are
         visible
       - uploading: the Save button
         is disabled and a spinner
         shows while the cropped Blob
         is being uploaded to
         Livewire's temp disk
     --}}
<div
    x-data="imageCropper({
        property: @js($property),
        aspectRatio: {{ (float) $aspectRatio }},
        outputWidth: {{ (int) $outputWidth }},
        outputHeight: {{ (int) $outputHeight }},
    })"
    class="space-y-3"
    data-test="{{ $dataTest }}-cropper-wrapper"
>
    <input
        type="file"
        x-ref="fileInput"
        @change="onFileChange($event)"
        accept="image/jpeg,image/png"
        {{-- This file input is NOT bound to
             wire:model -- the cropper reads
             it manually, extracts the file,
             and uploads the cropped Blob to
             the matching Livewire property
             via $wire.upload(). That keeps
             the user from accidentally
             uploading an un-cropped 50 MB
             original; only the cropped
             result lands on the server. --}}
        data-test="{{ $dataTest }}"
        class="block w-full text-sm text-zinc-900 file:mr-4 file:rounded-md file:border-0 file:bg-zinc-900 file:px-3 file:py-2 file:text-sm file:font-medium file:text-white hover:file:bg-zinc-800 dark:text-zinc-100 dark:file:bg-white dark:file:text-zinc-900 dark:hover:file:bg-zinc-200"
    />

    {{-- Cropper canvas. Hidden by
         default; x-show reveals it
         once the user has picked a
         file. The img inside is the
         one Cropper.js mounts onto
         (its src is set programmatically
         via `mountCropper()`). --}}
    <div
        x-show="state === 'editing' || state === 'uploading'"
        x-cloak
        class="space-y-3"
        data-test="{{ $cropperTest }}"
    >
        <div
            class="relative w-full overflow-hidden rounded-md border border-zinc-200 bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-800"
            style="aspect-ratio: {{ (float) $aspectRatio }} / 1;"
        >
            <img
                x-ref="canvas"
                class="block max-h-[480px] w-full"
                :src="sourceUrl"
                alt=""
            />
        </div>

        <div
            x-show="errorMessage"
            x-cloak
            class="rounded-md border border-red-200 bg-red-50 p-2 text-sm text-red-700 dark:border-red-800 dark:bg-red-950 dark:text-red-300"
            data-test="{{ $cropperTest }}-error"
        >
            <span x-text="errorMessage"></span>
        </div>

        <div class="flex items-center justify-between gap-2">
            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                {{ __('Drag to position the focus. Scroll or pinch to zoom.') }}
            </p>
            <div class="flex gap-2">
                <flux:button
                    variant="filled"
                    type="button"
                    @click="cancel"
                    x-bind:disabled="state === 'uploading'"
                    data-test="{{ $cropperTest }}-cancel"
                >
                    {{ __('Cancel') }}
                </flux:button>
                <flux:button
                    variant="primary"
                    type="button"
                    @click="save"
                    x-bind:disabled="state === 'uploading'"
                    data-test="{{ $cropperTest }}-save"
                >
                    <span x-show="state !== 'uploading'">{{ __('Use this crop') }}</span>
                    <span x-show="state === 'uploading'" x-cloak>{{ __('Uploading…') }}</span>
                </flux:button>
            </div>
        </div>
    </div>
</div>
