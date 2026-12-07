// The "sign in with a passkey" button.
//
// The scope lives in a bundled module (and not in an inline
// `x-data` object) because the CSP-safe build of Alpine -- the one
// Livewire ships when `livewire.csp_safe` is on -- cannot parse a
// function body. The behaviour is unchanged.

export function registerPasskeyVerify(Alpine) {
    Alpine.data('passkeyVerify', (config = {}) => ({
        supported: false,
        loading: false,
        error: null,

        // The routes are resolved on the server and handed to the
        // factory: an Alpine data factory may take an argument, and
        // the argument is an EXPRESSION the CSP parser understands.
        optionsRoute: config.optionsRoute ?? '',
        submitRoute: config.submitRoute ?? '',

        updateSupport() {
            this.supported = Boolean(window.Passkeys?.isSupported());
        },

        init() {
            this.updateSupport();

            window.addEventListener(
                'passkeys:ready',
                () => this.updateSupport(),
                { once: true },
            );
        },

        async verify() {
            this.loading = true;
            this.error = null;

            try {
                const response = await window.Passkeys.verify({
                    routes: {
                        options: this.optionsRoute,
                        submit: this.submitRoute,
                    },
                });

                Livewire.navigate(response.redirect || '/dashboard');
            } catch (e) {
                if (e.constructor?.name !== 'UserCancelledError') {
                    this.error = e.message;
                }
            } finally {
                this.loading = false;
            }
        },
    }));
}
