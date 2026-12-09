@props([
    // Livewire property name to upload the
    // cropped Blob to. The component must
    // have `use WithFileUploads` and a
    // matching public property.
    'property',

    // On-screen crop box dimensions in pixels.
    // The aspect ratio the user is locked to is
    // `viewportWidth / viewportHeight`. For a
    // 1:1 avatar use 250x250; for a 6:1 banner
    // use 432x72.
    'viewportWidth' => 250,
    'viewportHeight' => 250,

    // The "stage" the image is shown inside
    // (the Cropt `boundary`). MUST be at
    // least as big as the viewport in both
    // dimensions -- otherwise the crop box
    // can't be panned over the image. The
    // Cropt CSS hardcodes the boundary to
    // 320x320, which is fine for the avatar
    // (250x250 viewport) but too narrow for
    // the banner (432x72 viewport). Pass
    // `boundaryWidth` / `boundaryHeight` to
    // override the CSS defaults. The Alpine
    // factory applies these as inline styles
    // on the boundary element right after
    // `new Cropt(...)`.
    'boundaryWidth' => 320,
    'boundaryHeight' => 320,

    // Longest side of the OUTPUT file in pixels.
    // Cropt's `toBlob(size, ...)` scales the
    // cropped image so its longest side matches
    // this value, preserving the viewport's
    // aspect ratio.
    'outputSize' => 1024,

    // JPEG quality for the output Blob (0..1).
    // 0.92 matches the server's JPEG 85%
    // re-encode closely.
    'outputQuality' => 0.92,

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
     resources/js/player/image-cropper.js
     and instantiates `Cropt` (from the
     `cropt` npm package) on the
     `x-ref="cropt"` div below.

     The Cropt instance owns its own
     container / boundary / viewport
     markup and injects them into the
     mount div on `bind()`. The crop
     box's on-screen size is the
     `viewportWidth` / `viewportHeight`
     (in pixels); the output Blob's
     longest side is `outputSize`
     (preserves the viewport ratio).

     State machine:
       - idle (no file selected): the
         visible button shows "Choose
         file"; the cropper mount is
         hidden
       - editing (file selected, the
         user is dragging / zooming):
         the cropper mount is visible,
         the save / cancel buttons are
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
        viewportWidth: {{ (int) $viewportWidth }},
        viewportHeight: {{ (int) $viewportHeight }},
        boundaryWidth: {{ (int) $boundaryWidth }},
        boundaryHeight: {{ (int) $boundaryHeight }},
        outputSize: {{ (int) $outputSize }},
        outputQuality: {{ (float) $outputQuality }},
    })"
    class="space-y-3"
    data-test="{{ $dataTest }}-cropper-wrapper"
>
    <input
        type="file"
        x-ref="fileInput"
        x-on:change="onFileChange($event)"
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

    {{-- Cropt mount. Hidden by default;
         x-show reveals it once the user
         has picked a file. Cropt injects
         its own .cropt-container markup
         (boundary / viewport / image
         wrap / overlay) into this div on
         `bind()`. The `style` pins the
         mount's on-screen dimensions to
         the BOUNDARY size (not the viewport
         size) -- the boundary is the
         "stage" that contains the viewport
         and gives the user room to pan.
         If the mount were only as large
         as the viewport, the boundary
         (which is wider/taller) would
         overflow the mount div and its
         `cr-overlay` (positioned with
         `inset: 0` inside the boundary)
         would visually cover the Cancel
         / "Use this crop" buttons below.
         `overflow-hidden` on the mount
         is a belt-and-braces guard in
         case a future Cropt CSS change
         repositions the boundary. --}}
    <div
        x-show="state === 'editing' || state === 'uploading'"
        x-cloak
        class="space-y-3"
        data-test="{{ $cropperTest }}"
    >
        <div
            x-ref="cropt"
            class="mx-auto overflow-hidden"
            style="width: {{ (int) $boundaryWidth }}px; height: {{ (int) $boundaryHeight }}px;"
        ></div>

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
                    icon="x-mark"
                    type="button"
                    x-on:click="cancel"
                    x-bind:disabled="state === 'uploading'"
                    data-test="{{ $cropperTest }}-cancel"
                >
                    {{ __('Cancel') }}
                </flux:button>
                <flux:button
                    variant="primary"
                    icon="check"
                    type="button"
                    x-on:click="save"
                    x-bind:disabled="state === 'uploading'"
                    data-test="{{ $cropperTest }}-save"
                >
                    <span x-show="state !== 'uploading'">{{ __('Use this crop') }}</span>
                    <span x-show="state === 'uploading'" x-cloak x-text="'Uploading… ' + uploadProgress + '%'">Uploading…</span>
                </flux:button>
            </div>
        </div>

        {{-- Upload progress AT the image location. While the
             cropped Blob is in flight the cropper's own button
             shows the percent -- and this bar sits directly
             under the crop box, where the user's eye already
             is. The track edit modal ALSO mirrors the progress
             over the current-cover preview (see its
             `coverUploading` scope), so the feedback follows
             the image, not the button. --}}
        <div
            x-show="state === 'uploading'"
            x-cloak
            class="space-y-1"
            data-test="{{ $cropperTest }}-progress"
        >
            <div class="h-1.5 w-full overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700">
                <div
                    class="h-full rounded-full bg-rose-500 transition-all"
                    :style="'width: ' + uploadProgress + '%'"
                ></div>
            </div>
            <p class="text-right text-xs tabular-nums text-zinc-500 dark:text-zinc-400">
                {{ __('Uploading…') }} <span x-text="uploadProgress"></span>%
            </p>
        </div>
    </div>
</div>
