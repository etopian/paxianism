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
import { markUnsavedOnNavigate, clearUnsavedOnNavigate } from '../navigate-away.js';

//// The "expected size" is explicit in the Blade props:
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
//
// Why `_croptStorage` (a module-level WeakMap):
// Alpine wraps the entire component data in a
// reactive Proxy. When you store a Cropt instance
// as a property of the component data, every
// access (`this.cropt`, `this.cropt.bind(...)`,
// etc.) goes through that Proxy. Firefox enforces
// a per-class "brand" on private fields, and the
// Proxy doesn't carry the brand of the original
// Cropt class -- so `this.#stopRotateAnim()`
// inside `bind()` throws "can't access private
// field or method: object is not the right
// class". A leading-underscore property name
// doesn't help (Alpine's Proxy wraps the whole
// object, not individual keys). The only way to
// hand Cropt a Proxy-free reference is to keep
// the instance OUTSIDE the component data
// entirely.
//
// We use a `Map` keyed by the `property` name
// (e.g. `editAvatar`, `editBanner`) rather than
// the component (`this`) because Alpine creates
// a *new Proxy* for the data object on every
// call site -- `this` in `mountCropt()` (called
// from `onFileChange()`) is a different Proxy
// than `this` in `save()` (called from a Flux
// `<flux:button @click="save">`). Object-identity
// WeakMap lookups fail across those boundaries.
// The property name is a stable string that's
// unique per cropper on the page, and the Map
// is keyed by it instead. The cropper lifetime
// is tied to the modal lifetime, so we tear
// down the entry on `reset()` to avoid leaking
// instances when the user closes the modal
// and re-opens it.

import { Cropt } from 'cropt';
const _croptStorage = new Map();

function _getCropt(property) {
    return _croptStorage.get(property);
}

function _setCropt(property, instance) {
    if (instance) {
        _croptStorage.set(property, instance);
    } else {
        _croptStorage.delete(property);
    }
}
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

        // The "stage" the image is shown inside
        // (the Cropt `boundary`). MUST be at
        // least as big as the viewport in both
        // dimensions -- otherwise the crop box
        // can't be panned over the image. For
        // avatar: 320x320 (the Cropt default,
        // also 70px wider/taller than the
        // 250x250 viewport). For banner: 480x96
        // (fills the 480px modal content width
        // and gives 24px of vertical panning
        // room above the 72px viewport).
        boundaryWidth: config.boundaryWidth,
        boundaryHeight: config.boundaryHeight,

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

        // The UI state machine (see header comment).
        // The Cropt instance itself is NOT stored
        // here -- it's kept in the module-level
        // `_croptStorage` WeakMap, keyed by `this`,
        // so Alpine's reactive Proxy doesn't wrap
        // it (the Proxy would break Cropt's private
        // field access in Firefox -- see the header
        // comment for the full explanation).
        state: 'idle',

        // The currently-selected source file URL
        // (an `URL.createObjectURL` reference). Held
        // so we can `revokeObjectURL` on reset.
        sourceUrl: null,

        // The cropped-and-resized Blob URL, set
        // when the user clicks "Use this crop".
        // Surfaced to the page so the modal can
        // show the new avatar / banner immediately,
        // before the user clicks "Save changes"
        // and the file lands on the public disk.
        // Without this preview, the user has to
        // commit to the save to see what their
        // crop actually looks like in the final
        // aspect ratio.
        previewUrl: null,

        // Whether the upload failed. Surfaced
        // as an error message under the cropper
        // so the user can see what went wrong
        // without dev-tools.
        errorMessage: '',

        // 0..100 -- the byte progress of the
        // in-flight upload, straight from
        // Livewire's XHR progress events. Surfaced
        // on the cropper's own button AND broadcast
        // on the window (`cropper:{property}:upload-progress`)
        // so the page can render progress AT the
        // image location (the track edit modal shows
        // a progress bar over the current cover).
        uploadProgress: 0,

        // Alpine lifecycle hook. Sets up a
        // window-event listener so the parent
        // page can tear us down when the modal
        // closes -- even if the user used the
        // modal's main Cancel button (or the X,
        // or clicked outside), neither of which
        // go through this component's `cancel()`
        // method. Without this listener, the
        // Alpine `state` would stay at
        // 'editing' / 'uploading' across a
        // close+reopen cycle, the cropper UI
        // (the boundary, viewport, "Use this
        // crop" button) would still be visible
        // on the next open -- but with no
        // Cropt instance actually mounted (the
        // DOM was detached by the Livewire
        // re-render that came with the modal
        // close), so the user would see an
        // empty black rectangle where the image
        // should be.
        init() {
            // The edit modal is closed by two different code paths
            // (Cancel and Save changes), and neither of them goes
            // through the cropper's own cancel method -- so the
            // page broadcasts a "the modal is closed" event and
            // the cropper resets itself.
            //
            // The profile page broadcasts `profile-modal-closed`,
            // the community page `community-modal-closed`, the
            // track edit page `track-edit-modal-closed` (dispatched
            // by the `trackEditForm` factory's `$watch` on
            // `showEditModal`, so EVERY close path -- Cancel,
            // Save, the X, Escape, a click outside -- resets the
            // cropper).
            ['profile-modal-closed', 'community-modal-closed', 'track-edit-modal-closed'].forEach((event) => {
                window.addEventListener(
                    event,
                    () => {
                        this.reset();
                        this.clearPreview();
                    },
                );
            });
        },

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

            // The user is picking a new file --
            // any preview from a previous
            // "Use this crop" is no longer
            // relevant. Use clearPreview() so
            // the page reverts to the saved
            // image until the user confirms
            // the new crop.
            this.clearPreview();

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
            if (_getCropt(this.property)) {
                try {
                    _getCropt(this.property).destroy();
                } catch (_) {
                    // The DOM was already cleaned
                    // up by a Livewire re-render;
                    // nothing to do.
                }
                _setCropt(this.property, null);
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
            //
            // We store the instance in a module-level
            // WeakMap (`_croptStorage`) instead of as
            // a property on `this`. Alpine wraps the
            // entire component data in a reactive
            // Proxy so it can track reads / writes
            // for reactivity, and that Proxy doesn't
            // carry the private-field "brand" of the
            // original Cropt class. In Firefox, that
            // means `this.#stopRotateAnim()` inside
            // `bind()` throws "can't access private
            // field or method: object is not the
            // right class" -- the Proxy isn't the
            // class the private fields were declared
            // on. Keeping the instance out of the
            // component data and out of the Proxy
            // fixes it. A WeakMap keyed by `this`
            // means each Alpine instance still gets
            // its own Cropt instance, and the
            // entries are garbage-collected when
            // the component is destroyed.
            const __cropt = new Cropt(mountEl, {
                viewport: {
                    width: this.viewportWidth,
                    height: this.viewportHeight,
                    borderRadius: '4px',
                },
                enableResize: false,
                enableRotate: false,
                mouseWheelZoom: 'on',
            });
            _setCropt(this.property, __cropt);

            // Cropt's CSS hardcodes the boundary
            // (the image stage) and the zoom
            // slider to 320x320. That's fine
            // for a square avatar but wrong for
            // a 6:1 banner -- the boundary would
            // be smaller than the viewport in
            // width, and the user couldn't pan
            // the image left/right to position
            // the crop box. Override the inline
            // styles to size the boundary +
            // slider to the configured dimensions
            // (with a small "stage" buffer so
            // the crop box can be panned around
            // the image).
            //
            // For the avatar: boundary = 320x320
            // (the Cropt default, also 70px wider
            // and 70px taller than the 250x250
            // viewport, so the user can pan).
            // For the banner: boundary = 480x96
            // (fills the 480px modal content
            // width and gives 24px of vertical
            // panning room above the 72px
            // viewport).
            _getCropt(this.property).elements.boundary.style.width = this.boundaryWidth + 'px';
            _getCropt(this.property).elements.boundary.style.height = this.boundaryHeight + 'px';
            _getCropt(this.property).elements.zoomerWrap.style.width = this.boundaryWidth + 'px';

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
                await _getCropt(this.property).bind(this.sourceUrl);
            } catch (e) {
                this.errorMessage = e && e.message ? e.message : 'Could not load image.';
                this.state = 'idle';
                if (this.sourceUrl) {
                    URL.revokeObjectURL(this.sourceUrl);
                    this.sourceUrl = null;
                }
                if (_getCropt(this.property)) {
                    try {
                        _getCropt(this.property).destroy();
                    } catch (_) {
                        // The DOM was already cleaned
                        // up by a Livewire re-render;
                        // nothing to do.
                    }
                    _setCropt(this.property, null);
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
            if (!_getCropt(this.property)) {
                return;
            }
            if (this.state === 'uploading') {
                return;
            }

            this.state = 'uploading';
            this.errorMessage = '';
            this.uploadProgress = 0;

            // Tell the page the upload has started. The track edit
            // modal listens for this to (a) show a progress bar AT
            // the cover image and (b) disable the modal's "Save
            // changes" button -- the user asked: "disable the save
            // button or show progress on the save button until it
            // is uploaded".
            window.dispatchEvent(new CustomEvent(
                `cropper:${this.property}:upload-started`,
                { detail: { property: this.property } },
            ));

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
                blob = await _getCropt(this.property).toBlob(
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

            // Build a preview URL from the
            // freshly-cropped Blob BEFORE handing
            // it to Livewire. The page can use
            // this to show the new avatar / banner
            // in real time as soon as the user
            // clicks "Use this crop" -- they no
            // longer have to commit to the save to
            // see what their crop looks like in
            // the final aspect ratio. Revoke the
            // previous preview URL first so we
            // don't leak object URLs.
            if (this.previewUrl) {
                URL.revokeObjectURL(this.previewUrl);
            }
            this.previewUrl = URL.createObjectURL(blob);

            // Broadcast a window event so the
            // profile page (and anything else
            // listening) can swap its hero
            // image / avatar / banner preview
            // to the freshly-cropped Blob URL
            // in real time. We use `property`
            // (e.g. `editAvatar` / `editBanner`)
            // as the event-name suffix so the
            // two previews don't collide and
            // the page can listen to the one
            // it cares about.
            window.dispatchEvent(new CustomEvent(
                `cropper:${this.property}:preview-ready`,
                { detail: { property: this.property, previewUrl: this.previewUrl } },
            ));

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
            //
            // The fifth callback is Livewire's
            // PROGRESS callback -- it receives
            // the XHR progress event whose
            // `detail.progress` is 0..100. We
            // store the percent on the factory
            // (the cropper's button shows it)
            // and broadcast it so the page can
            // show progress AT the image
            // location.
            const broadcastProgress = (progress) => {
                this.uploadProgress = progress;
                window.dispatchEvent(new CustomEvent(
                    `cropper:${this.property}:upload-progress`,
                    { detail: { property: this.property, progress } },
                ));
            };

            const broadcastFinished = (ok) => {
                window.dispatchEvent(new CustomEvent(
                    `cropper:${this.property}:upload-finished`,
                    { detail: { property: this.property, ok } },
                ));
            };

            // THE NAVIGATE-AWAY GUARD: this is a MANUAL `$wire.upload`
            // -- it bypasses Livewire's own `livewire-upload-*`
            // events, so the site-wide guard would never see it. One
            // token per cropper property (the avatar, the track
            // cover, the playlist banner each carry their own), so
            // two croppers in flight never clear each other's guard
            // (see resources/js/navigate-away.js).
            markUnsavedOnNavigate('cropper:' + this.property);

            const settled = () => {
                clearUnsavedOnNavigate('cropper:' + this.property);
            };

            try {
                await this.$wire.upload(
                    this.property,
                    file,
                    () => {
                        broadcastFinished(true);
                        this.reset();
                        settled();
                    },
                    (error) => {
                        broadcastFinished(false);
                        this.state = 'editing';
                        this.errorMessage = error || 'Upload failed.';
                        settled();
                    },
                    (event) => {
                        broadcastProgress(event && event.detail
                            ? event.detail.progress
                            : 0);
                    },
                );
            } catch (e) {
                broadcastFinished(false);
                this.state = 'editing';
                this.errorMessage = e && e.message ? e.message : 'Upload failed.';
                settled();
            }
        },

        // Called by the visible "Cancel"
        // button. Discards the cropper and
        // the source file reference so the
        // user can pick a different file
        // (or close the modal entirely).
        cancel() {
            this.reset();
            // The user explicitly bailed on
            // this crop -- any preview is now
            // stale. Revoke it so the page
            // reverts to the saved image.
            this.clearPreview();
        },

        // Internal reset: tears down the
        // cropper, revokes the source object
        // URL, clears the file input so the
        // user can re-pick the same file.
        //
        // IMPORTANT: this does NOT revoke
        // `previewUrl`. The preview is the
        // user's "what the new avatar /
        // banner will look like" anchor --
        // we keep it visible until they
        // explicitly start over (cancel)
        // or pick a different file
        // (onFileChange). Without this,
        // the live preview the user just
        // saw at "Use this crop" would
        // disappear the moment the upload
        // completes, defeating the whole
        // "see the result before saving"
        // feature.
        reset() {
            if (_getCropt(this.property)) {
                // Cropt's `destroy()` removes the
                // boundary / viewport / overlay
                // nodes it injected into the mount
                // div. Livewire re-renders can
                // happen between the upload and
                // this reset() (e.g. if the parent
                // component is re-rendering in
                // response to the upload), and
                // those re-renders can detach the
                // Cropt nodes from the DOM. When
                // that happens, destroy()'s
                // `Node.removeChild` throws
                // `NotFoundError: ... is not a
                // child of this node`. The
                // instances have already been
                // torn down visually; we just
                // need to forget the reference.
                // Swallow the error and continue
                // so the rest of reset() (source
                // URL revoke, state transition)
                // still runs.
                try {
                    _getCropt(this.property).destroy();
                } catch (_) {
                    // The DOM was already cleaned
                    // up by a Livewire re-render;
                    // nothing to do.
                }
                _setCropt(this.property, null);
            }
            if (this.sourceUrl) {
                URL.revokeObjectURL(this.sourceUrl);
                this.sourceUrl = null;
            }
            this.errorMessage = '';
            this.uploadProgress = 0;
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

        // Explicit "start over" entry point.
        // Called when the user wants to
        // discard the preview (e.g. picks a
        // new file after seeing the old
        // crop, or closes the modal). Distinct
        // from reset() so the post-upload
        // reset() can keep `previewUrl`
        // around for visual confirmation.
        clearPreview() {
            if (this.previewUrl) {
                URL.revokeObjectURL(this.previewUrl);
                this.previewUrl = null;
                window.dispatchEvent(new CustomEvent(
                    `cropper:${this.property}:preview-cleared`,
                    { detail: { property: this.property } },
                ));
            }
        },
    }));
}
