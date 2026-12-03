<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The dark / light appearance of the site.
 *
 * The visitor's choice lives in their localStorage
 * (`flux-appearance`), which only the CLIENT can read -- but the
 * SERVER has to render the `class` attribute on the `<html>`
 * element, and here is why:
 *
 * Livewire's `wire:navigate` swap syncs the `<html>` element's
 * attributes from the page it fetches:
 *
 *     // Livewire's replaceHtmlAttributes()
 *     Array.from(current.attributes).forEach(attribute => {
 *         if (! fetched.hasAttribute(attribute.name)) {
 *             current.removeAttribute(attribute.name)
 *         }
 *     })
 *
 * The `dark` class is added by JavaScript at runtime, so the
 * fetched page's `<html>` tag carries NO class attribute -- and
 * Livewire therefore REMOVES the live `dark` class for the
 * duration of the swap. The new content is inserted (and
 * style-computed) inside that window, so it briefly paints in
 * light mode: a white flash over the page, and the cards' borders
 * animate back to dark.
 *
 * Rendering the class server-side fixes it: the fetched page
 * carries `class="dark"`, so Livewire keeps the class instead of
 * removing it, and the new content is never painted light.
 *
 * For the server to know the mode, the client MIRRORS it into a
 * cookie (`paxianism-appearance`) -- see `partials/head.blade.php`
 * and the appearance toggle. The cookie is a mirror, not the
 * source of truth: localStorage still wins, and the anti-flicker
 * script still sets the class before the first paint.
 */
final class Appearance
{
    /**
     * The cookie that mirrors the visitor's appearance choice.
     */
    public const COOKIE = 'paxianism-appearance';

    /**
     * Whether the visitor's saved appearance is dark.
     */
    public static function isDark(): bool
    {
        return request()->cookie(self::COOKIE) === 'dark';
    }

    /**
     * The class attribute for the `<html>` element.
     *
     * An empty string for the light mode -- the attribute is still
     * rendered, so Livewire's attribute sync finds a `class` on
     * both sides and leaves it alone.
     */
    public static function htmlClass(): string
    {
        return self::isDark() ? 'dark' : '';
    }
}
