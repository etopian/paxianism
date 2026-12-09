// Alpine factory for the TRACK EDIT MODAL's form scope.
//
// The form needs two kinds of client state:
//   1. the active TAB (`details` / `lyrics` / `advanced`) -- pure
//      view switching, no Livewire roundtrip per click;
//   2. the COVER UPLOAD state -- whether the image cropper's
//      cropped Blob is currently in flight (`coverUploading`), how
//      far it has gotten (`coverProgress`, 0..100), and the live
//      preview of the crop (`coverPreviewUrl`, a blob URL).
//
// The upload state exists because the user asked for progress AT
// the image location and a GATED save button: "provide a progress
// when the image is selected so let users know it is being
// uploaded and disable the save button or show progress on the
// save button until it is uploaded but the user need to see
// progress when they select the image at the image location."
//
// The state is fed by WINDOW EVENTS dispatched by the shared
// image-cropper factory (`resources/js/player/image-cropper.js`):
//   - `cropper:editCover:upload-started`
//   - `cropper:editCover:upload-progress`   (detail.progress 0..100)
//   - `cropper:editCover:upload-finished`   (detail.ok true/false)
//   - `cropper:editCover:preview-ready`     (detail.previewUrl)
//   - `cropper:editCover:preview-cleared`
//
// The listeners live here in a bundled module (and not in inline
// `x-on:` attributes) for TWO reasons:
//   - the CSP-safe build of Alpine cannot parse a function body,
//     so an inline `x-on:` could only hold a single assignment --
//     which is fine for setting one flag but cannot reset BOTH
//     `coverUploading` and `coverProgress` in one statement;
//   - HTML lowercases attribute names, and the event names carry
//     the camelCase property (`cropper:editCover:...`) -- an inline
//     `x-on:cropper:editCover:...` would listen for the lowercased
//     name and NEVER fire. (The profile page solves the same
//     problem the same way -- see `cropper-preview.js`.)
//
// The factory also watches the Livewire property that opens the
// modal (`showEditModal`): the modal can be closed by FOUR paths
// (Cancel, Save changes, the X, a click outside / Escape) and only
// the first two go through the component's `closeEditModal()`. The
// watch covers them all: when the modal closes, the factory
// broadcasts `track-edit-modal-closed` (the shared cropper listens
// for it and tears itself down) and clears its own preview state.
//
// The watch is `$wire.$watch(...)` and NOT Alpine's `this.$watch`:
// `showEditModal` lives on the LIVWIRE component, so Alpine's own
// watcher would resolve the name against the ALPINE stack -- and
// in the CSP-safe build that resolution THROWS "Undefined
// variable: showEditModal" (one console line per re-evaluation,
// one failed smoke test).
//
// WHY a form-level scope: the save button sits in the modal
// FOOTER, far from the cover field. Both read the same state, so
// the state lives on the one scope that contains them both --
// the <form>.

export function registerTrackEditForm(Alpine) {
    Alpine.data('trackEditForm', (config = {}) => ({
        // The active tab of the edit modal (the tab strip's
        // buttons set it; the panels show/hide on it).
        tab: config.initialTab ?? 'details',

        // Whether the cropped cover Blob is currently in flight
        // to Livewire's temp disk. The save button binds its
        // disabled state to this.
        coverUploading: false,

        // 0..100 -- the byte progress of the in-flight upload,
        // mirrored from the cropper's progress events. Shown on
        // the save button and in the cover field's progress bar.
        coverProgress: 0,

        // The blob-URL preview of the freshly cropped cover. The
        // current-cover <img> binds its src to this (falling back
        // to the saved cover), so the user sees their crop AT the
        // image location the moment they confirm it -- before
        // they commit with "Save changes".
        coverPreviewUrl: null,

        init() {
            const started = 'cropper:editCover:upload-started';
            const progress = 'cropper:editCover:upload-progress';
            const finished = 'cropper:editCover:upload-finished';
            const previewReady = 'cropper:editCover:preview-ready';
            const previewCleared = 'cropper:editCover:preview-cleared';

            window.addEventListener(started, () => {
                this.coverUploading = true;
                this.coverProgress = 0;
            });

            window.addEventListener(progress, (e) => {
                this.coverProgress = e.detail ? e.detail.progress : 0;
            });

            window.addEventListener(finished, () => {
                this.coverUploading = false;
            });

            window.addEventListener(previewReady, (e) => {
                this.coverPreviewUrl = e.detail ? e.detail.previewUrl : null;
            });

            window.addEventListener(previewCleared, () => {
                this.coverPreviewUrl = null;
            });

            // Close watcher. Fires for EVERY path that closes the
            // modal (Cancel, Save, the X, Escape, click-outside) --
            // they all flip `showEditModal` to false. Broadcast the
            // close so the shared cropper tears itself down, and
            // drop this scope's preview state.
            this.$wire.$watch('showEditModal', (open) => {
                if (open) {
                    return;
                }

                window.dispatchEvent(new CustomEvent('track-edit-modal-closed'));

                this.coverUploading = false;
                this.coverProgress = 0;
                this.coverPreviewUrl = null;
            });
        },
    }));
}
