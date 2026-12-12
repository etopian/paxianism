// The upload form's client-side state.
//
// The form does two things that need a browser: it shows a PREVIEW
// of the picked cover, and it reports the PROGRESS of the uploads.
//
// The progress is the reason this module exists. A music file is big
// (up to 50 MB), and the browser's file input gives NO feedback while
// it travels to the server -- the artist stares at a frozen page
// wondering whether the upload died. So the form uploads the files
// MANUALLY (`$wire.upload(name, file, finish, error, progress)`),
// which hands the byte progress back, and the page shows it:
//
//   - at the COVER (the artwork tile carries the progress bar);
//   - at the AUDIO field (the field carries its own bar);
//   - on the SAVE button (it is disabled until both are done --
//     saving mid-upload would commit a file that is not there yet).
//
// The TITLE is filled by the SERVER, not here: the rule "a title the
// artist typed is theirs, a title the file gave is not" belongs to
// one place (`App\Livewire\Tracks\Upload`), and the browser only
// tells the server the file's name (`prefillTitleFromFileName`).
// The server then decides -- which is also race-free: the upload and
// the prefill are two separate requests, and only the server can say
// which one arrived first.
//
// Everything lives in a bundled module because the CSP-safe build of
// Alpine (the one Livewire ships when `livewire.csp_safe` is on) has
// no `URL` global and cannot parse an inline object with methods.

import { markUnsavedOnNavigate, clearUnsavedOnNavigate } from './navigate-away.js';

export function registerTrackUploadForm(Alpine) {
    Alpine.data('trackUploadForm', (config = {}) => ({
        // The local object URL of the picked cover (the file the
        // browser still holds). Null when the artist picked nothing.
        coverPreview: config.initialCover ?? null,

        // Whether the AUDIO file is in flight, and how far it got
        // (0..100).
        audioUploading: false,
        audioProgress: 0,

        // The same for the COVER image.
        coverUploading: false,
        coverProgress: 0,

        // Whether ANY upload is in flight -- the save button is
        // gated on it.
        get uploading() {
            return this.audioUploading || this.coverUploading;
        },

        // The percent the save button shows: the audio's while the
        // audio travels, else the cover's.
        get progress() {
            if (this.audioUploading) {
                return this.audioProgress;
            }

            if (this.coverUploading) {
                return this.coverProgress;
            }

            return 0;
        },

        // The artist picked the AUDIO file.
        pickAudio(event) {
            const file = event?.target?.files?.[0] ?? null;

            if (! file) {
                return;
            }

            // The title (and the track link that follows it) are
            // filled by the SERVER from the file name -- the server
            // owns the rule, so a title the artist typed is never
            // clobbered.
            this.$wire.call('prefillTitleFromFileName', file.name);

            this.upload('audio', file, 'audio');
        },

        // The artist picked the COVER image.
        pickCover(event) {
            const file = event?.target?.files?.[0] ?? null;

            if (! file) {
                return;
            }

            // The local preview: the artist sees their cover before
            // it has travelled to the server.
            this.coverPreview = URL.createObjectURL(file);

            this.upload('cover', file, 'cover');
        },

        // Upload a file to a Livewire property, reporting the byte
        // progress. `channel` is the prefix of the state the
        // progress belongs to ('audio' / 'cover').
        upload(property, file, channel) {
            this[channel + 'Uploading'] = true;
            this[channel + 'Progress'] = 0;

            // THE NAVIGATE-AWAY GUARD: this is a MANUAL
            // `$wire.upload` -- it bypasses Livewire's own
            // `livewire-upload-*` events, so the site-wide guard
            // would never see it. The token is per-channel so two
            // concurrent uploads never clear each other's guard
            // (see resources/js/navigate-away.js).
            markUnsavedOnNavigate('track-upload-' + channel);

            const onSettled = () => {
                clearUnsavedOnNavigate('track-upload-' + channel);
            };

            this.$wire.upload(
                property,
                file,
                () => {
                    this[channel + 'Uploading'] = false;
                    this[channel + 'Progress'] = 100;
                    onSettled();
                },
                () => {
                    this[channel + 'Uploading'] = false;
                    onSettled();
                },
                (event) => {
                    this[channel + 'Progress'] = event && event.detail
                        ? event.detail.progress
                        : 0;
                },
            );
        },
    }));
}
