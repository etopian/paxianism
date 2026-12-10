// The share drop-down of the ALBUM / PLAYLIST page header.
//
// Its direction is "auto": the menu opens BELOW the
// button while there is room for it and ABOVE it when
// the toolbar sits too close to the bottom of the
// viewport (a short window, a zoomed page, a mobile
// browser with the keyboard open).
//
// The measurement lives HERE, in a module, for two
// reasons: the CSP-safe build of Alpine cannot parse a
// function body in an inline expression, and the browser
// globals it needs (`window.innerHeight`,
// `getBoundingClientRect`) are not part of the Alpine
// scope -- an expression that names them fails at
// runtime with "Undefined variable: X" and takes the
// whole scope down with it.
//
// The menu keeps its own `x-show`, so the state is
// Alpine's: the button toggles it, a click outside or
// the Escape key closes it.

const GAP = 8; // px between the button and the menu

export function registerShareDropdown(Alpine) {
    Alpine.data('shareDropdown', () => ({
        // Is the menu open?
        open: false,
        // Does it open UPWARD? (false = downward, the
        // default)
        up: false,

        toggle() {
            this.open = ! this.open;

            if (this.open) {
                // Measure AFTER the menu is on the screen --
                // its height is what decides the direction.
                // The first paint is downward, the measurement
                // corrects it a tick later.
                this.up = false;
                this.$nextTick(() => {
                    this.up = this.shouldOpenUp();
                });
            }
        },

        close() {
            this.open = false;
        },

        // The room below the button vs the room above it.
        shouldOpenUp() {
            const trigger = this.$refs.trigger;
            const menu = this.$refs.menu;

            if (! trigger || ! menu) {
                return false;
            }

            const rect = trigger.getBoundingClientRect();
            const below = window.innerHeight - rect.bottom;
            const above = rect.top;
            const needed = menu.offsetHeight + GAP;

            // Only flip when there is genuinely more room
            // ABOVE -- otherwise the menu would hang out of
            // the top of the screen, which is worse than
            // hanging out of the bottom.
            return below < needed && above > below;
        },
    }));
}
