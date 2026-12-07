// The article editor's "Insert image" scope.
//
// The scope lives in a bundled module (and not in an inline `x-data`
// object) because the CSP-safe build of Alpine -- the one Livewire
// ships when `livewire.csp_safe` is on -- cannot parse a function
// body.
//
// The flow: the file input calls `onImagePick()` (which remembers
// the caret), the file is uploaded through Livewire, the server
// stores it on the public disk and hands back the URL, and the
// snippet is spliced into the markdown at the remembered caret.

export function registerArticleEditor(Alpine) {
    Alpine.data('articleEditor', () => ({
        // Where the cursor is in the markdown textarea. The uploaded
        // image is inserted there.
        caret: 0,
        uploadingImage: false,
        imageError: '',

        // Remember where the caret was.
        rememberCaret() {
            const area = this.$refs.body;

            if (area) {
                this.caret = area.selectionStart;
            }
        },

        // The user picked a file.
        async onImagePick(event) {
            const input = event.target;
            const file = input && input.files && input.files[0];

            if (! file) {
                return;
            }

            this.uploadingImage = true;
            this.imageError = '';
            this.rememberCaret();

            try {
                await this.$wire.upload(
                    'bodyImage',
                    file,
                    async () => {
                        this.uploadingImage = false;
                        input.value = '';

                        // The server stored the file (or refused
                        // it -- then the message is in the error bag
                        // and there is no URL to insert).
                        const url = this.$wire.uploadedImageUrl;

                        if (! url) {
                            return;
                        }

                        const position = await this.$wire.call(
                            'insertImage',
                            this.caret,
                        );

                        // Put the cursor back where the image
                        // landed.
                        this.$nextTick(() => {
                            const area = this.$refs.body;

                            if (! area) {
                                return;
                            }

                            area.focus();

                            const at = typeof position === 'number'
                                ? position
                                : area.value.length;

                            area.setSelectionRange(at, at);
                        });
                    },
                    (error) => {
                        this.uploadingImage = false;
                        this.imageError = error
                            || 'The image could not be uploaded.';
                        input.value = '';
                    },
                );
            } catch (e) {
                this.uploadingImage = false;
                this.imageError = (e && e.message)
                    ? e.message
                    : 'The image could not be uploaded.';
                input.value = '';
            }
        },
    }));
}
