// Color extraction utility for the track page's hero waveform.
//
// Uses the [colorthief](https://www.npmjs.com/package/colorthief) npm
// package (Lokesh Dhakar, MIT -- the actively-maintained v3.x of
// color-thief, distinct from the older `color-thief` v2.x
// package) to pull the dominant color from the track's cover
// image, then derives a light variant (mixed toward white) and a
// dark variant (the dominant color itself, optionally darkened)
// for the waveform's unplayed / played bars.
//
// Why this is a separate module (and not inlined into
// card-waveform.js):
//
//   1. The card grid renders a dozen cards per profile page. Running
//      color extraction on every card's cover image would mean a
//      dozen image loads and a dozen palette computations on first
//      paint. Most of those images are off-screen (lazy-loaded by
//      the browser), so the palette would be wrong anyway. Color
//      extraction is a track-PAGE-only feature.
//
//   2. The extraction logic is small and self-contained, so it
//      belongs in its own module that card-waveform.js can import
//      if (and only if) the caller passes a `coverImageUrl`.
//
// CORS note: colorthief reads pixel data from a <canvas> drawn
// from the image. Tainted canvases throw on `getImageData()`. The
// cover image is served from our own `/storage/...` route, which
// is same-origin, so the default <img> load works. If a future
// deployment puts the cover on a CDN, the <img> will need
// `crossorigin="anonymous"` and the CDN will need to send
// `Access-Control-Allow-Origin`. The error path below catches the
// SecurityError and falls back to the default zinc colors so a
// broken CORS config can't leave the page blank.
//
// The `colorthief` v3.x API differs from the v2.x `color-thief`
// package. The new package returns rich `Color` objects with
// `.hex()`, `.css()`, `.isDark`, `.textColor` methods (we use
// `.hex()` and `.array()` below). The sync variant
// `getColorSync()` is used here so we don't have to await the
// extraction -- the color extraction is fire-and-forget from
// the cardWaveform factory's perspective, and the returned
// promise's resolution is what triggers `setOptions()` on the
// WaveSurfer instance.

import { getColorSync, getColor } from 'colorthief';

/**
 * Load an image URL and return an HTMLImageElement once it's
 * decoded. Resolves on `load` (not just `complete`) so the
 * pixels are actually available when the caller runs colorthief.
 *
 * The image is NOT appended to the DOM -- we only need it as a
 * pixel source for the canvas. Creating and detaching it costs
 * nothing; the browser holds the decoded bitmap until the next
 * GC cycle.
 */
function loadImage(url) {
    return new Promise((resolve, reject) => {
        const img = new Image();
        // Same-origin covers work without crossorigin. A future
        // CDN-backed cover would need `img.crossOrigin = 'anonymous'`
        // AND a permissive CORS response header on the image.
        img.onload = () => {
            if (img.decode) {
                img.decode()
                    .then(() => resolve(img))
                    .catch(() => resolve(img)); // decode() can fail on tiny images; load() already fired
            } else {
                resolve(img);
            }
        };
        img.onerror = () => reject(new Error(`Failed to load cover image: ${url}`));
        img.src = url;
    });
}

/**
 * Mix a color toward white by `amount` (0..1). amount=0 returns
 * the original color; amount=1 returns pure white. Used for the
 * waveform's "unplayed" bars (a lighter version of the dominant
 * cover color).
 */
function mixWithWhite(rgb, amount) {
    const r = Math.round(rgb[0] + (255 - rgb[0]) * amount);
    const g = Math.round(rgb[1] + (255 - rgb[1]) * amount);
    const b = Math.round(rgb[2] + (255 - rgb[2]) * amount);
    return [r, g, b];
}

/**
 * Darken a color by `amount` (0..1). amount=0 returns the
 * original color; amount=1 returns pure black. Used for the
 * waveform's "played" bars (a slightly darker version of the
 * dominant cover color so the progress segment reads as a
 * distinct, foregrounded slice of the wave).
 */
function darken(rgb, amount) {
    const r = Math.round(rgb[0] * (1 - amount));
    const g = Math.round(rgb[1] * (1 - amount));
    const b = Math.round(rgb[2] * (1 - amount));
    return [r, g, b];
}

/**
 * Convert an [r, g, b] triplet to a CSS hex string (#rrggbb).
 */
function rgbToHex(rgb) {
    return '#' + rgb.map((c) => c.toString(16).padStart(2, '0')).join('');
}

/**
 * Extract the dominant color from a cover image URL and return
 * both a light variant (for unplayed bars) and a dark variant
 * (for played bars), as CSS hex strings.
 *
 * Returns `null` if the image can't be loaded or the canvas is
 * tainted. The caller is expected to fall back to the default
 * zinc / rose colors in that case.
 *
 * @param {string} imageUrl Absolute or path-relative URL to the
 *   cover image. Must be same-origin (or CORS-permitted) for the
 *   canvas read to succeed.
 * @returns {Promise<{light: string, dark: string, dominant: string} | null>}
 */
export async function extractColorsFromImage(imageUrl) {
    if (! imageUrl) {
        return null;
    }
    let img;
    try {
        img = await loadImage(imageUrl);
    } catch {
        return null;
    }
    let dominantRgb;
    try {
        // `getColorSync` runs the quantizer on the image's pixels
        // immediately and returns a `Color` instance (or `null`
        // for a too-small / all-transparent image). The `Color`
        // object exposes `.array()` (an `[r, g, b]` tuple),
        // `.hex()` (`#rrggbb`), `.isDark`, `.textColor`, etc.
        // We use `.array()` for the math below; `.hex()` is also
        // available if a future caller wants the raw dominant
        // color string without the light / dark derivations.
        //
        // `getColor` (the async variant) is the same algorithm
        // but yields to the event loop, which is useful for
        // very large images. Cover images are square
        // ~500-1000px JPEG / WebP, well below any threshold
        // where the sync version would block the UI thread
        // noticeably, so we use the sync version.
        const color = getColorSync(img);
        if (! color) {
            return null;
        }
        dominantRgb = color.array();
    } catch {
        // Tainted canvas (CORS), or the image is too small for
        // the quantizer to sample.
        return null;
    }
    if (! Array.isArray(dominantRgb) || dominantRgb.length < 3) {
        return null;
    }
    // Light = dominant mixed 60% toward white (the unplayed bars
    // sit on a light page background; 60% gives enough saturation
    // to read as the cover's color while still being muted
    // enough to not fight the foreground text).
    //
    // Dark = dominant darkened by 20% (the played bars are the
    // focus slice; 20% darkening gives them visual weight without
    // going so dark that the page's zinc-700 text fails contrast
    // checks against them).
    const lightRgb = mixWithWhite(dominantRgb, 0.6);
    const darkRgb = darken(dominantRgb, 0.2);
    return {
        dominant: rgbToHex(dominantRgb),
        light: rgbToHex(lightRgb),
        dark: rgbToHex(darkRgb),
    };
}
