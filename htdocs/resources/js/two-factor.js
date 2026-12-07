// The two-factor authentication screens.
//
// The scopes live in a bundled module (and not in inline `x-data`
// objects) because the CSP-safe build of Alpine -- the one Livewire
// ships when `livewire.csp_safe` is on -- cannot parse a function
// body (and cannot evaluate the `?.` / `??` operators either).

export function registerTwoFactor(Alpine) {
    // The two-factor CHALLENGE page (the login step that asks for
    // the code of the authenticator app).
    Alpine.data('twoFactorChallenge', (config = {}) => ({
        // Whether the recovery-code field is shown (the server
        // knows: the visitor already tried a code once).
        showRecoveryInput: config.showRecoveryInput ?? false,
        code: '',
        recovery_code: '',

        init() {
            if (! this.showRecoveryInput) {
                this.focusOtp();
            }
        },

        // Focus the first input of the OTP field.
        focusOtp() {
            this.$nextTick(() => {
                const wrapper = this.$refs.otp;
                const input = wrapper && typeof wrapper.querySelector === 'function'
                    ? wrapper.querySelector('input')
                    : null;

                if (input && typeof input.focus === 'function') {
                    input.focus();
                }
            });
        },

        // Switch between the OTP field and the recovery-code field.
        toggleInput() {
            this.showRecoveryInput = ! this.showRecoveryInput;

            this.code = '';
            this.recovery_code = '';

            this.$nextTick(() => {
                if (this.showRecoveryInput) {
                    const input = this.$refs.recovery_code;

                    if (input && typeof input.focus === 'function') {
                        input.focus();
                    }
                } else {
                    this.focusOtp();
                }
            });
        },
    }));

    // The two-factor SETUP modal (the settings page): the manual
    // setup key and its "copy" button.
    Alpine.data('twoFactorSetupModal', (config = {}) => ({
        // The manual setup key (the one the user can type into an
        // authenticator app by hand).
        manualSetupKey: config.manualSetupKey ?? '',
        copied: false,

        // Focus the first input of the OTP field.
        focusFirstInput() {
            this.$nextTick(() => {
                const input = this.$el.querySelector('input');

                if (input && typeof input.focus === 'function') {
                    input.focus();
                }
            });
        },

        // Copy the manual setup key to the clipboard.
        async copy() {
            try {
                await navigator.clipboard.writeText(this.manualSetupKey);
                this.copied = true;
                setTimeout(() => {
                    this.copied = false;
                }, 1500);
            } catch (e) {
                console.warn('Could not copy to clipboard');
            }
        },
    }));
}
