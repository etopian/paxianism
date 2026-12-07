// The "copied to the clipboard" confirmation.
//
// The scope lives in a bundled module (and not in an inline
// `x-data` object) because the CSP-safe build of Alpine -- the one
// Livewire ships when `livewire.csp_safe` is on -- cannot parse a
// function body. See `resources/js/appearance-toggle.js` for the
// same reasoning.

export function registerCopyToast(Alpine) {
    Alpine.data('copyToast', (config = {}) => ({
        visible: false,
        message: '',
        timer: null,

        // The messages are translated on the server and handed to the
        // factory as `config` -- an Alpine data factory may take an
        // argument, and the argument is an EXPRESSION the CSP parser
        // understands (a call with an object literal).
        successMessage: config.successMessage ?? '',
        failureMessage: config.failureMessage ?? '',

        show(detail) {
            this.message = detail?.ok === false
                ? this.failureMessage
                : (detail?.message || this.successMessage);

            this.visible = true;

            clearTimeout(this.timer);
            this.timer = setTimeout(() => {
                this.visible = false;
            }, 2500);
        },
    }));
}
