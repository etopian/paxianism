// The cover preview of the upload form.
//
// The scope lives in a bundled module (and not in an inline
// `x-data` object) because the CSP-safe build of Alpine -- the one
// Livewire ships when `livewire.csp_safe` is on -- has no `URL`
// global, so `URL.createObjectURL(file)` cannot be written in an
// attribute: the parser does not know the global and the whole
// scope would fail with it.
//
// The preview is a local object URL: the file is never uploaded by
// the browser, Livewire's file upload does that.

export function registerUploadCover(Alpine) {
    Alpine.data('uploadCover', (config = {}) => ({
        // The preview of the picked cover (a local object URL), or
        // the temporary URL of the file that is already uploaded.
        coverPreview: config.initial ?? null,

        // The user picked a file: make a local preview of it.
        preview(event) {
            const file = event?.target?.files?.[0] ?? null;

            this.coverPreview = file
                ? URL.createObjectURL(file)
                : null;
        },
    }));
}
