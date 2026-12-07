// The scope of the track share modal.
//
// The scope lives in a bundled module (and not in an inline `x-data`
// object) because the CSP-safe build of Alpine -- the one Livewire
// ships when `livewire.csp_safe` is on -- cannot parse a function
// body.
//
// The modal shows two tabs: "Share" (the link, the copy button and
// the per-network targets) and "Embed" (the ready-to-paste iframe
// snippet). The link, the targets and the snippet are built SERVER
// side, so they always point at the track's CURRENT url.
//
// The copy button and the native share sheet are pure client side
// (the clipboard / `navigator.share`).

export function registerShareModal(Alpine) {
    Alpine.data('shareModal', (config = {}) => ({
        tab: 'share',
        url: config.url ?? '',
        embedCode: config.embedCode ?? '',
        trackTitle: config.trackTitle ?? '',
        trackArtist: config.trackArtist ?? '',
        copied: false,
        failed: false,
        embedCopied: false,
        nativeShare: typeof navigator !== 'undefined'
            && typeof navigator.share === 'function',

        // Copy a text to the clipboard.
        //
        // Only claim success when the clipboard really took the
        // text -- otherwise tell the user to copy it by hand (the
        // field next to the button is selectable).
        async copy(text, flag) {
            let ok = false;

            try {
                await navigator.clipboard.writeText(text);
                ok = true;
            } catch (e) {
                // Fallback for browsers without the async
                // clipboard API (or a non-secure context).
                const field = document.createElement('textarea');
                field.value = text;
                field.setAttribute('readonly', '');
                field.style.position = 'absolute';
                field.style.left = '-9999px';
                document.body.appendChild(field);
                field.select();

                try {
                    ok = document.execCommand('copy');
                } catch (e) {
                    ok = false;
                }

                document.body.removeChild(field);
            }

            if (flag === 'embed') {
                this.embedCopied = ok;
            } else {
                this.copied = ok;
                this.failed = ! ok;
            }

            setTimeout(() => {
                this.copied = false;
                this.failed = false;
                this.embedCopied = false;
            }, 2000);
        },

        // Open the native share sheet (the button is only rendered
        // on the platforms that have one).
        async share() {
            if (! this.nativeShare) {
                return;
            }

            try {
                await navigator.share({
                    title: this.trackTitle,
                    text: this.trackArtist
                        ? this.trackTitle + ' — ' + this.trackArtist
                        : this.trackTitle,
                    url: this.url,
                });
            } catch (e) {
                // The user dismissed the sheet.
            }
        },
    }));
}
