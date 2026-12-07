/**
 * Article image gallery / lightbox.
 *
 * The article read view
 * (resources/views/livewire/articles/show.blade.php)
 * adds `data-article-gallery` to the body
 * container when the article has 3+ images.
 * The gallery factory queries for `<img>`
 * tags inside the container and groups them
 * into a click-to-open lightbox. Each image
 * is clickable, and a fullscreen overlay
 * shows the image with a "prev" / "next" /
 * "close" UI.
 *
 * Implementation: vanilla JS, no library.
 * The markup lives in the article read view
 * -- the factory wires up the click handlers
 * on init.
 *
 * Pin: the gallery is registered on the
 * `articleGallery` Alpine data factory name
 * in `resources/views/livewire/articles/
 * show.blade.php`. The HTML overlay is
 * appended to `<body>` on first open and
 * shared across opens.
 */

const articleGalleryState = {
    images: [],
    currentIndex: 0,
    overlay: null,
    isOpen: false,
};

function buildOverlay() {
    if (articleGalleryState.overlay) {
        return articleGalleryState.overlay;
    }

    const overlay = document.createElement('div');
    overlay.setAttribute('data-article-gallery-overlay', '');
    overlay.setAttribute('role', 'dialog');
    overlay.setAttribute('aria-modal', 'true');
    overlay.setAttribute('aria-label', 'Image gallery');
    overlay.className =
        'fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4 backdrop-blur-sm';
    overlay.style.display = 'none';

    overlay.innerHTML = `
        <button type="button" data-article-gallery-close
            class="absolute right-4 top-4 z-10 inline-flex h-10 w-10 items-center justify-center rounded-full bg-white/10 text-white transition hover:bg-white/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
            aria-label="Close gallery">
            <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                <path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z"/>
            </svg>
        </button>
        <button type="button" data-article-gallery-prev
            class="absolute left-4 top-1/2 z-10 inline-flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full bg-white/10 text-white transition hover:bg-white/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
            aria-label="Previous image">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <path d="M15 19l-7-7 7-7"/>
            </svg>
        </button>
        <img data-article-gallery-image
            class="max-h-[90vh] max-w-[90vw] rounded object-contain shadow-2xl"
            alt="" />
        <button type="button" data-article-gallery-next
            class="absolute right-4 top-1/2 z-10 inline-flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full bg-white/10 text-white transition hover:bg-white/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
            aria-label="Next image">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <path d="M9 5l7 7-7 7"/>
            </svg>
        </button>
        <div data-article-gallery-counter
            class="absolute bottom-4 left-1/2 -translate-x-1/2 rounded-full bg-white/10 px-3 py-1 text-xs text-white tabular-nums">
        </div>
    `;

    document.body.appendChild(overlay);

    overlay.addEventListener('click', (e) => {
        // Close only when clicking
        // the backdrop, not the
        // image itself or the
        // controls.
        if (e.target === overlay) {
            close();
        }
    });

    overlay.querySelector('[data-article-gallery-close]').addEventListener('click', close);
    overlay.querySelector('[data-article-gallery-prev]').addEventListener('click', prev);
    overlay.querySelector('[data-article-gallery-next]').addEventListener('click', next);

    articleGalleryState.overlay = overlay;
    return overlay;
}

function open(index) {
    articleGalleryState.currentIndex = index;
    articleGalleryState.isOpen = true;

    const overlay = buildOverlay();
    overlay.style.display = 'flex';
    document.body.style.overflow = 'hidden';

    update();
}

function close() {
    articleGalleryState.isOpen = false;
    if (articleGalleryState.overlay) {
        articleGalleryState.overlay.style.display = 'none';
    }
    document.body.style.overflow = '';
}

function next() {
    if (articleGalleryState.images.length === 0) {
        return;
    }
    articleGalleryState.currentIndex =
        (articleGalleryState.currentIndex + 1) % articleGalleryState.images.length;
    update();
}

function prev() {
    if (articleGalleryState.images.length === 0) {
        return;
    }
    articleGalleryState.currentIndex =
        (articleGalleryState.currentIndex - 1 + articleGalleryState.images.length) %
        articleGalleryState.images.length;
    update();
}

function update() {
    if (!articleGalleryState.overlay) {
        return;
    }

    const image = articleGalleryState.overlay.querySelector(
        '[data-article-gallery-image]',
    );
    const counter = articleGalleryState.overlay.querySelector(
        '[data-article-gallery-counter]',
    );

    const current = articleGalleryState.images[articleGalleryState.currentIndex];
    if (current) {
        image.src = current.src;
        image.alt = current.alt || '';
    }

    counter.textContent = `${articleGalleryState.currentIndex + 1} / ${articleGalleryState.images.length}`;
}

function handleKeydown(e) {
    if (!articleGalleryState.isOpen) {
        return;
    }
    if (e.key === 'Escape') {
        close();
    } else if (e.key === 'ArrowRight') {
        next();
    } else if (e.key === 'ArrowLeft') {
        prev();
    }
}

if (typeof window !== 'undefined') {
    window.addEventListener('keydown', handleKeydown);
}

export function registerArticleGallery() {
    if (typeof window === 'undefined') {
        return;
    }

    window.articleGallery = function articleGallery() {
        return {
            init() {
                const root = this.$el || this.$root;
                if (!root) {
                    return;
                }

                // Collect the images.
                // The `data-article-gallery`
                // attribute is on the
                // container; the `<img>`
                // elements inside are
                // what the gallery
                // presents.
                const imgs = root.querySelectorAll('img');

                imgs.forEach((img, index) => {
                    img.style.cursor = 'zoom-in';
                    img.setAttribute('data-article-gallery-thumb', '');
                    img.addEventListener('click', (e) => {
                        e.preventDefault();
                        e.stopPropagation();
                        articleGalleryState.images = Array.from(imgs).map((i) => ({
                            src: i.src,
                            alt: i.alt,
                        }));
                        open(index);
                    });
                });
            },
        };
    };
}
