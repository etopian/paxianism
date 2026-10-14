// Alpine data factory for the image cropper used on the
// profile edit modal. Two slots share this factory:
// `avatar` (1:1, square) and `banner` (6:1, wide).
//
// The user picks a file from the file input, Cropt
// (the cropper library) shows the image inside a viewport
// locked to the target aspect ratio, the user drags /
// zooms to set the focus, and on Save the cropped Blob
// is sent back to the Livewire component via
// `$wire.upload()`. Cropt's `toBlob(size, type, quality)`
// gives us the resized image directly -- the server-side
// `App\Support\ImageProcessor` re-validates the size as a
// defense in depth against hand-crafted requests, but
// for the happy path the file is already in the target
// dimensions and format.
//
// The "expected size" is explicit in the Blade props:
//   - `viewportWidth` / `viewportHeight`: the on-screen
//     crop box dimensions in pixels (the ratio of these
//     is the aspect ratio the user is locked to)
//   - `outputSize`: the longest side of the OUTPUT
//     file in pixels (passed to Cropt's `toBlob`)
//   - `outputQuality`: the JPEG quality (0..1)
//
// State machine:
//
//   idle     -- no file selected, the file input
//               is the only thing in the UI
//   editing  -- a file is selected, the cropper
//               canvas is visible, the user is
//               dragging / zooming
//   uploading -- the user clicked Save; the Blob is
//               being uploaded to Livewire's temp
//               store. The cropper stays visible
//               but the Save button is disabled
//               and a spinner shows.
//
// Re-picking the same file: after a successful
// upload, the file input is reset to empty so the
// user can pick the same file again if they want to
// re-crop it. Without this, the browser's `change`
// event would not fire on a second selection of the
// same file.

import { Cropt } from 'cropt';

export function registerImageCropper(Alpine) {
    Alpine.data('imageCropper', (config) => ({
        // The Livewire property name to upload the
        // cropped Blob to. Bound on the Livewire
        // component as `public $editAvatar;` (or
        // `editBanner;`). The upload is delivered
        // via `$wire.upload('editAvatar', file, ...)`
        // -- the property gets the path of the
        // temp file on Livewire's temp disk, and
        // the action picks it up from there.
        property: config.property,

        // The on-screen crop box dimensions in
        // pixels. The ratio (width / height) is the
        // aspect ratio the user is locked to. For
        // avatar: 250x250 (1:1). For banner: 432x72
        // (6:1).
        viewportWidth: config.viewportWidth,
        viewportHeight: config.viewportHeight,

        // The longest side of the OUTPUT file in
        // pixels. Passed to `cropt.toBlob(size, type,
        // quality)` -- Cropt preserves the viewport's
        // aspect ratio and scales the cropped image
        // so its longest side equals this value.
        // For avatar: 1024 (1:1 -> 1024x1024). For
        // banner: 2480 (6:1 -> 2480x413).
        outputSize: config.outputSize,

        // JPEG quality for the output Blob (0..1).
        // Mirrors the server's `output_quality` (85)
        // so the server-side re-encode is a small
        // re-compress, not a big downsize.
        outputQuality: config.outputQuality ?? 0.92,

        // Cropt state. `cropt` is the Cropt
        // instance, set after the first file is
        // picked. `state` is the UI state machine
        // (see header comment).
        cropt: null,
        state: 'idle',

        // The currently-selected source file URL
        // (an `URL.createObjectURL` reference). Held
        // so we can `revokeObjectURL` on reset.
        sourceUrl: null,

        // Whether the upload failed. Surfaced
        // as an error message under the cropper
        // so the user can see what went wrong
        // without dev-tools.
        errorMessage: '',

        // Called by `@change="onFileChange"` on
        // the <input type="file">. Sets up the
        // Cropt instance on the mount div using
        // an object URL created from the picked
        // file.
        async onFileChange(event) {
            const input = event.target;
            const file = input.files && input.files[0];
            if (!file) {
                return;
            }

            this.errorMessage = '';

            // Cropt is dependent on its container
            // being visible when bind() is called.
            // The mount div is inside an `x-show`
            // that's reactive on `state === 'editing'
            // || state === 'uploading'`, so we
            // transition to 'editing' FIRST (which
            // makes the div visible) and then call
            // bind() on the next tick. Calling
            // bind() on a still-hidden element
            // makes Cropt log warnings about
            // missing container dimensions.
            this.state = 'editing';

            this.sourceUrl = URL.createObjectURL(file);

            await this.$nextTick();
            await this.mountCropt();
        },

        async mountCropt() {
            const mountEl = this.$refs.cropt;
            if (!mountEl) {
                this.errorMessage = 'Could not find cropper mount element.';
                this.state = 'idle';
                return;
            }

            // Tear down any previous Cropt instance
            // before creating a new one. This handles
            // the case where the user picks a file,
            // cancels, picks a new file: the old
            // instance would otherwise be orphaned.
            if (this.cropt) {
                this.cropt.destroy();
                this.cropt = null;
            }

            // Build the Cropt instance. The
            // `viewport.width` and `viewport.height`
            // are the on-screen crop box dimensions
            // in pixels; their ratio is the aspect
            // ratio the user is locked to. We
            // disable the rotation / resize handles
            // because the user is just picking a
            // focus point -- rotation is rare for
            // avatars / banners, and resizing the
            // viewport would just re-derive the same
            // aspect ratio.
            this.cropt = new Cropt(mountEl, {
                viewport: {
                    width: this.viewportWidth,
                    height: this.viewportHeight,
                    borderRadius: '4px',
                },
                enableResize: false,
                enableRotate: false,
                mouseWheelZoom: 'on',
            });

            try {
                // `bind()` is async -- it loads
                // the image, calculates the
                // initial crop state, and
                // resolves when the user can
                // interact with the cropper.
                // The object URL is owned by
                // Cropt after this resolves
                // (the image is in the DOM),
                // so we revoke it on
                // success to free the
                // browser's blob memory.
                await this.cropt.bind(this.sourceUrl);
            } catch (e) {
                this.errorMessage = e && e.message ? e.message : 'Could not load image.';
                this.state = 'idle';
                if (this.sourceUrl) {
                    URL.revokeObjectURL(this.sourceUrl);
                    this.sourceUrl = null;
                }
                if (this.cropt) {
                    this.cropt.destroy();
                    this.cropt = null;
                }
            }
        },

        // Called by the visible "Save" button.
        // Extracts the cropped image as a Blob
        // (using `toBlob` with the expected size
        // and quality), wraps it as a File, and
        // calls `$wire.upload(property, file, ...)`
        // so Livewire's WithFileUploads picks it
        // up and writes it to the temp disk.
        async save() {
            if (!this.cropt) {
                return;
            }
            if (this.state === 'uploading') {
                return;
            }

            this.state = 'uploading';
            this.errorMessage = '';

            let blob;
            try {
                // `toBlob(size, type, quality)`
                // returns a Promise. `size` is
                // the longest side of the output
                // in pixels; Cropt preserves
                // the viewport's aspect ratio.
                // The default `type` is
                // 'image/webp', but we want
                // JPEG so the server-side
                // re-encode is a small
                // re-compress, not a format
                // conversion. The default
                // `quality` is 1 (lossless),
                // which is way too big for a
                // 2480x413 banner; 0.92
                // matches the size the server
                // would produce at quality 85.
                blob = await this.cropt.toBlob(
                    this.outputSize,
                    'image/jpeg',
                    this.outputQuality,
                );
            } catch (e) {
                this.state = 'editing';
                this.errorMessage = e && e.message ? e.message : 'Could not extract cropped image.';
                return;
            }

            if (!blob) {
                this.state = 'editing';
                this.errorMessage = 'Could not encode cropped image.';
                return;
            }

            // Wrap the Blob as a File so
            // Livewire's upload handler
            // accepts it. The filename
            // doesn't matter (Livewire
            // overwrites it on the temp
            // disk) but we keep the slot
            // name for traceability.
            const file = new File(
                [blob],
                `${this.property}.jpg`,
                { type: 'image/jpeg', lastModified: Date.now() },
            );

            // Hand the File to Livewire. The
            // `property` on the Livewire
            // component (e.g. `editAvatar`)
            // gets set to the temp file
            // path. The cropper UI is reset
            // AFTER the upload completes so
            // the user can see the spinner
            // for the duration of the
            // network call.
            try {
                await this.$wire.upload(this.property, file, () => {
                    this.reset();
                }, (error) => {
                    this.state = 'editing';
                    this.errorMessage = error || 'Upload failed.';
                });
            } catch (e) {
                this.state = 'editing';
                this.errorMessage = e && e.message ? e.message : 'Upload failed.';
            }
        },

        // Called by the visible "Cancel"
        // button. Discards the cropper and
        // the source file reference so the
        // user can pick a different file
        // (or close the modal entirely).
        cancel() {
            this.reset();
        },

        // Internal reset: tears down the
        // cropper, revokes the object URL,
        // clears the file input so the
        // user can re-pick the same file.
        reset() {
            if (this.cropt) {
                this.cropt.destroy();
                this.cropt = null;
            }
            if (this.sourceUrl) {
                URL.revokeObjectURL(this.sourceUrl);
                this.sourceUrl = null;
            }
            this.errorMessage = '';
            this.state = 'idle';

            // Reset the hidden file input so
            // picking the same file again
            // fires `change` (the browser
            // suppresses it for an
            // already-selected file).
            const input = this.$refs.fileInput;
            if (input) {
                input.value = '';
            }
        },
    }));
}
