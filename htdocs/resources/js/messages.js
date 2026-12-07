// The scopes of the messaging UI.
//
// They live in a bundled module (and not in inline `x-data` objects)
// because the CSP-safe build of Alpine -- the one Livewire ships
// when `livewire.csp_safe` is on -- cannot parse a function body
// (and cannot evaluate the `?.` / `??` operators either).
//
// Two scopes live here:
//
//   - `messagesIcon`      -- the header badge and its pop-up;
//   - `messageComposer`   -- the message box (Enter sends).

export function registerMessages(Alpine) {
    // The message icon in the header.
    //
    // The scope holds the "is the pop-up open" flag. It starts
    // closed and is flipped open when the arrival arrives. The
    // pop-up closes itself after ten seconds (and tells the
    // server, so it does not come back on the next poll).
    Alpine.data('messagesIcon', () => ({
        open: false,

        // A new message arrived.
        show() {
            this.open = true;
        },

        // The pop-up closes itself after ten seconds.
        scheduleClose() {
            setTimeout(() => {
                this.open = false;
                this.$wire.dismiss();
            }, 10000);
        },
    }));

    // The message box of a conversation.
    //
    // Enter sends the message, Shift+Enter inserts a newline (the
    // SoundCloud / Twitter convention, the same as the track
    // page's comment composer). The handler submits the FORM
    // (`requestSubmit()`), so the same code path runs as when the
    // Send button is clicked: the deferred `wire:model` value
    // travels with the request and Livewire's `wire:submit` calls
    // `reply()`.
    //
    // Two guards: an empty box does not send, and an IME
    // composition (`event.isComposing`) is never interrupted --
    // pressing Enter to confirm a candidate would otherwise send
    // the half-typed message.
    Alpine.data('messageComposer', () => ({
        onKeydown(event) {
            if (event.shiftKey || event.isComposing) {
                return;
            }

            const field = event.target;

            if (! field || ! field.value || field.value.trim() === '') {
                return;
            }

            event.preventDefault();

            const form = field.closest('form');

            if (form) {
                form.requestSubmit();
            }
        },
    }));
}
