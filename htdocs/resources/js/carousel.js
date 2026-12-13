// The `fluxCarousel` Alpine scope -- the behaviour of the app's OWN
// `<flux:carousel>` component (`resources/views/flux/carousel.blade.php`).
//
// The Flux Pro package is not installed, so the app ships its own
// carousel with the parts it needs: a single row of slides with
// native touch scrolling, plus PREV / NEXT arrows that scroll one
// slide at a time and disable themselves at either end.
//
// The scope lives in a bundled module because the CSP-safe build of
// Alpine cannot parse a function body in an inline expression, and
// the scroll arithmetic needs the browser globals (`window`) that
// an inline expression cannot reach either.
//
// The arrows in the Blade view carry `:disabled="! canPrev"` /
// `:disabled="! canNext"` -- plain property reads, which the
// CSP-safe grammar understands -- and start SERVER-DISABLED, so
// nothing is clickable in the brief window before Alpine boots.
// `init()` measures the viewport and flips the right-hand arrow on
// as soon as there is something to scroll towards.
//
// Scrolling itself is native (`overflow-x-auto` + scroll snap), so
// touch screens drag and swipe for free; the arrows are for the
// pointer.

export function registerFluxCarousel(Alpine) {
    Alpine.data('fluxCarousel', () => ({
        // Whether each arrow has somewhere to go. Both start
        // false (agreeing with the server-rendered `disabled`
        // attribute) and `init()` corrects them immediately.
        canPrev: false,
        canNext: false,

        init() {
            this.update();

            // Scrolling (touch, trackpad, the snap) and window
            // resizes both change which way the arrows point.
            this._onScroll = () => this.update();
            this._onResize = () => this.update();

            this.$refs.viewport.addEventListener('scroll', this._onScroll, { passive: true });
            window.addEventListener('resize', this._onResize);
        },

        destroy() {
            this.$refs.viewport.removeEventListener('scroll', this._onScroll);
            window.removeEventListener('resize', this._onResize);
        },

        update() {
            const viewport = this.$refs.viewport;
            const max = viewport.scrollWidth - viewport.clientWidth;

            // The 1px tolerance swallows the fractional
            // `scrollLeft` values of zoomed / subpixel layouts.
            this.canPrev = viewport.scrollLeft > 1;
            this.canNext = viewport.scrollLeft < max - 1;
        },

        prev() {
            this._scroll(-1);
        },

        next() {
            this._scroll(1);
        },

        // Scroll one SLIDE per press (the Pro carousel's
        // behaviour), not one page: the row reads better when the
        // visitor walks it tile by tile.
        _scroll(direction) {
            const viewport = this.$refs.viewport;

            viewport.scrollBy({
                left: direction * this._step(),
                behavior: 'smooth',
            });
        },

        _step() {
            const viewport = this.$refs.viewport;
            const slides = Array.from(viewport.children);

            if (slides.length === 0) {
                return viewport.clientWidth;
            }

            const gap = parseFloat(window.getComputedStyle(viewport).columnGap) || 0;

            return slides[0].getBoundingClientRect().width + gap;
        },
    }));
}
