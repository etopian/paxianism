// The passkey registration form.
//
// The scope lives in a bundled module (and not in an inline
// `x-data` object) because the CSP-safe build of Alpine -- the one
// Livewire ships when `livewire.csp_safe` is on -- cannot parse a
// function body. The behaviour is unchanged.

/**
 * A sensible default name for the passkey: "Chrome on Mac".
 */
function defaultPasskeyName() {
    const ua = navigator.userAgent;

    const browser = [
        { pattern: /Edg|Edge/, name: 'Edge' },
        { pattern: /OPR|Opera|OPiOS/, name: 'Opera' },
        { pattern: /Firefox|FxiOS/, name: 'Firefox' },
        { pattern: /Chrome|CriOS/, name: 'Chrome' },
        { pattern: /Safari/, name: 'Safari' },
    ].find(({ pattern }) => pattern.test(ua))?.name;

    const os = [
        { pattern: /iPhone/, name: 'iPhone' },
        { pattern: /iPad|Macintosh(?=.*Mobile)/, name: 'iPad' },
        { pattern: /Android/, name: 'Android' },
        { pattern: /Mac/, name: 'Mac' },
        { pattern: /Windows/, name: 'Windows' },
    ].find(({ pattern }) => pattern.test(ua))?.name;

    return [browser, os].filter(Boolean).join(' on ') || '';
}

export function registerPasskeyRegistration(Alpine) {
    Alpine.data('passkeyRegistration', () => ({
        supported: false,
        showForm: false,
        name: '',
        loading: false,
        error: null,

        updateSupport() {
            this.supported = Boolean(window.Passkeys?.isSupported());
        },

        init() {
            this.name = defaultPasskeyName();
            this.updateSupport();

            window.addEventListener(
                'passkeys:ready',
                () => this.updateSupport(),
                { once: true },
            );
        },

        async register() {
            if (!this.name.trim()) return;

            this.loading = true;
            this.error = null;

            try {
                await window.Passkeys.register({ name: this.name });
                this.name = '';
                this.showForm = false;
                await this.$wire.loadPasskeys();
            } catch (e) {
                if (e.constructor?.name !== 'UserCancelledError') {
                    this.error = e.message;
                }
            } finally {
                this.loading = false;
            }
        },

        cancel() {
            this.showForm = false;
            this.name = '';
            this.error = null;
        },

        // The name field is focused as soon as the form appears.
        // The `$nextTick` callback is a FUNCTION, which the CSP-safe
        // Alpine cannot evaluate from an attribute -- so it lives
        // here, in the module.
        focusNameInput() {
            this.$nextTick(() => {
                const input = this.$refs.passkeyNameInput;

                if (input && typeof input.focus === 'function') {
                    input.focus();
                }
            });
        },
    }));
}
