// Alpine data factory for the image cropper used on the
// profile edit modal. Two slots share this factory:
// `avatar` (1:1, square) and `banner` (6:1, wide).
// The user picks a file from the file input, the
// cropper shows the image inside a viewport with the
// target aspect ratio, the user drags / zooms to set
// the focus, and on Save the cropped Blob is sent
// back to the Livewire component via `$wire.upload()`.
//
// Cropper.js v1.x is the JS library behind this. The
// library is bundled by Vite (see package.json) and
// imported into the main `resources/js/app.js` so we
// don't pay the cost of a separate Vite entry.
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
//   done     -- upload finished; the component
//               state resets to idle, the file
//               input is cleared (so re-picking
//               the same file triggers another
//               `change` event)
//
// Re-picking the same file: after a successful
// upload, the file input is reset to empty so the
// user can pick the same file again if they want to
// re-crop it. Without this, the browser's `change`
// event would not fire on a second selection of the
// same file.

import Cropper from 'cropperjs';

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

        // Aspect ratio for the crop viewport.
        // `1` for avatars (square), `6` for the
        // 6:1 banner. Cropper.js locks the
        // viewport to this ratio and the user
        // can only drag/zoom within it.
        aspectRatio: config.aspectRatio,

        // Max output width / height (informational;
        // the server is the source of truth on
        // resize, but we surface the same cap
        // client-side so the user knows the final
        // resolution they'll get).
        outputWidth: config.outputWidth,
        outputHeight: config.outputHeight,

        // Cropper state. `cropper` is the
        // Cropper.js instance, set after the
        // first file is picked and the canvas
        // is mounted. `state` is the UI state
        // machine (see header comment).
        cropper: null,
        state: 'idle',

        // The currently-selected source file.
        // Held as a reference so the user can
        // cancel a crop and re-pick the same
        // file (the input's `change` event
        // won't re-fire for the same file
        // without a manual reset).
        sourceFile: null,
        sourceUrl: null,

        // Whether the upload failed. Surfaced
        // as an error message under the cropper
        // so the user can see what went wrong
        // without dev-tools.
        errorMessage: '',

        // Alpine x-refs we need. `fileInput` is
        // the hidden <input type="file"> the
        // user picks from. `canvas` is the
        // <img> the Cropper.js instance mounts
        // onto. `trigger` is the visible
        // "Choose file" button (a <label>
        // wrapping the file input).
        fileInputEl: null,
        canvasEl: null,

        init() {
            // Cache the x-refs the Alpine init
            // already resolved. We don't call
            // `$refs` here because init runs
            // before x-refs are attached; we
            // hook into the `mounted` lifecycle
            // for that, or just read $refs
            // lazily on each method.
        },

        // Called by `@change="onFileChange"` on
        // the <input type="file">. Sets up the
        // Cropper.js instance on the canvas
        // <img> using an object URL created
        // from the picked file.
        onFileChange(event) {
            const input = event.target;
            const file = input.files && input.files[0];
            if (!file) {
                return;
            }

            this.errorMessage = '';
            this.sourceFile = file;
            this.sourceUrl = URL.createObjectURL(file);

            // Wait for the canvas <img> to
            // pick up the new src before
            // mounting Cropper.js on it. The
            // x-show is reactive, so the img
            // might not be in the DOM yet on
            // the same tick the user picks the
            // file. `nextTick` flushes the
            // x-show so the img is mounted.
            this.$nextTick(() => {
                this.mountCropper();
            });
        },

        mountCropper() {
            this.canvasEl = this.$refs.canvas;
            if (!this.canvasEl) {
                this.errorMessage = 'Could not mount cropper canvas.';
                return;
            }

            // Set the image src to the
            // object URL. The img is in the
            // DOM (x-show revealed it via the
            // state === 'editing' branch);
            // Cropper.js will read its
            // naturalWidth / naturalHeight to
            // build the crop box.
            this.canvasEl.src = this.sourceUrl;

            // Build the Cropper.js instance.
            // `aspectRatio` is the W/H of
            // the viewport; Cropper.js
            // constrains the crop box to this
            // ratio. `viewMode: 1` limits the
            // crop box to the image bounds
            // (the user can't drag the image
            // out of frame). `autoCropArea: 1`
            // makes the crop box fill the
            // canvas on first render so the
            // user starts with the whole
            // image visible and can zoom
            // in / drag to focus.
            if (this.cropper) {
                this.cropper.destroy();
                this.cropper = null;
            }

            this.cropper = new Cropper(this.canvasEl, {
                aspectRatio: this.aspectRatio,
                viewMode: 1,
                autoCropArea: 1,
                responsive: true,
                restore: false,
                modal: true,
                guides: true,
                center: true,
                highlight: false,
                background: false,
                movable: true,
                rotatable: false,
                scalable: false,
                zoomable: true,
                zoomOnTouch: true,
                zoomOnWheel: true,
                wheelZoomRatio: 0.1,
                minContainerWidth: 320,
                minContainerHeight: 240,
            });

            this.state = 'editing';
        },

        // Called by the visible "Save" button.
        // Extracts the cropper's current canvas
        // (the cropped + zoomed region) as a
        // Blob, converts to a File, and calls
        // `$wire.upload(property, file, ...)`
        // so Livewire's WithFileUploads picks
        // it up and writes it to the temp
        // disk. After the upload finishes,
        // the modal's `Save changes` button
        // (which submits the form) will send
        // the file path to `UpdateProfile`,
        // which moves it to the public disk.
        async save() {
            if (!this.cropper) {
                return;
            }
            if (this.state === 'uploading') {
                return;
            }

            this.state = 'uploading';
            this.errorMessage = '';

            // The cropper's `getCroppedCanvas`
            // method returns an HTML canvas
            // element with the cropped region
            // drawn at the original image's
            // resolution. We pin the output
            // size to the server's
            // outputWidth / outputHeight so
            // we don't ship a 5 MB cropped
            // blob to Livewire's temp store.
            const cropWidth = this.outputWidth;
            const cropHeight = this.outputHeight;

            const canvas = this.cropper.getCroppedCanvas({
                width: cropWidth,
                height: cropHeight,
                minWidth: cropWidth,
                minHeight: cropHeight,
                maxWidth: cropWidth,
                maxHeight: cropHeight,
                fillColor: '#ffffff',
                imageSmoothingEnabled: true,
                imageSmoothingQuality: 'high',
            });

            if (!canvas) {
                this.state = 'editing';
                this.errorMessage = 'Could not extract cropped image.';
                return;
            }

            // canvas.toBlob returns a Blob
            // with the cropped image at
            // JPEG quality 0.92 -- close to
            // the server's 85% so the
            // server-side re-encode is a
            // small re-compress, not a big
            // downsize.
            const blob = await new Promise((resolve) => {
                canvas.toBlob((b) => resolve(b), 'image/jpeg', 0.92);
            });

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
            if (this.cropper) {
                this.cropper.destroy();
                this.cropper = null;
            }
            if (this.sourceUrl) {
                URL.revokeObjectURL(this.sourceUrl);
                this.sourceUrl = null;
            }
            this.sourceFile = null;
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

        // Computed: the aspect ratio as a
        // string like `1 / 1` (CSS aspect
        // ratio syntax). Used as the
        // `style="aspect-ratio: ..."` on
        // the cropper viewport so the
        // container matches the crop box
        // ratio even before the image
        // loads.
        get aspectRatioCss() {
            return `${this.aspectRatio} / 1`;
        },
    }));
}
