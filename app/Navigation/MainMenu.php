<?php

declare(strict_types=1);

namespace App\Navigation;

/**
 * Single source of truth for the in-app menu.
 *
 * The `layouts/app` header (resources/views/layouts/app/header.blade.php)
 * used to declare the menu twice -- once for the desktop top navbar and
 * once for the mobile sidebar -- with the same icon, label, and route
 * data typed out by hand in two places. Adding a new item meant
 * editing both blocks in lockstep; missing one would leave the menu
 * inconsistent across form factors.
 *
 * This class collapses that to one declarative spec. Both surfaces
 * iterate the same array; the Blade template is responsible only for
 * the markup, not the data. The shape of each item is:
 *
 *   key              string  Stable identifier (used as a map key
 *                           when callers want to look items up by
 *                           name -- e.g. tests asserting the
 *                           presence of a specific entry).
 *   label            string  Human-readable label, passed through
 *                           __() at the call site for translation.
 *   icon             string  Flux icon name. The Flux components
 *                           resolve the name to an SVG; this
 *                           spec keeps the names as plain strings
 *                           so the menu is portable.
 *   route            string  Laravel route name. The Blade template
 *                           calls route($item['route']) to render
 *                           the href. Omit for placeholder / non-
 *                           linked items (e.g. the disabled Search
 *                           entry, which currently has no route).
 *   routes           ?list<string>  Optional. When set, the "is
 *                           current" check matches if ANY of these
 *                           route names is the active one. Use this
 *                           when one logical item corresponds to
 *                           multiple routes (e.g. Stream also
 *                           serves the legacy /home URL).
 *   external         bool    Render with target="_blank" and no
 *                           wire:navigate. Defaults to false.
 *   children         ?list<array>  Optional. When set, the item is
 *                           rendered as a dropdown / expandable
 *                           group, not a leaf. Children use the
 *                           same shape but without their own
 *                           `children` field.
 *
 * The `layouts/landing` header (public-facing pages) has a
 * structurally different menu (plain HTML, has a search form,
 * notifications, logout) and intentionally does NOT share this
 * spec -- the two surfaces are on different UX tracks. If a future
 * refactor wants to unify them, do it in a separate class so the
 * landing layout's quirks (guest / auth branches, search form)
 * stay legible.
 */
final class MainMenu
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function appItems(): array
    {
        return [
            [
                'key' => 'dashboard',
                'label' => 'Dashboard',
                'icon' => 'layout-grid',
                'route' => 'dashboard',
            ],
            [
                'key' => 'stream',
                'label' => 'Stream',
                'icon' => 'musical-note',
                'route' => 'stream.index',
                // Legacy `/home` redirect lands on Stream; both
                // route names resolve to the Stream page.
                'routes' => ['stream.index', 'home'],
            ],
            [
                'key' => 'upload',
                'label' => 'Upload',
                'icon' => 'arrow-up-tray',
                'route' => 'tracks.upload',
            ],
            [
                'key' => 'communities',
                'label' => 'Communities',
                'icon' => 'user-group',
                'route' => 'communities.discover',
                // Active on any community sub-page (the
                // individual community feed, the post
                // show page, the mods list, etc.) so
                // the "Communities" navbar item stays
                // highlighted while the user is
                // browsing a specific community.
                'routes' => [
                    'communities.discover',
                    'communities.show',
                    'communities.submit',
                    'communities.settings',
                    'communities.mods',
                    'communities.modlog',
                    'communities.banned',
                    'community_posts.show',
                ],
            ],
            [
                'key' => 'library',
                'label' => 'Library',
                'icon' => 'rectangle-stack',
                'route' => null,
                'children' => [
                    [
                        'key' => 'library.tracks',
                        'label' => 'Tracks',
                        'icon' => 'queue-list',
                        'route' => 'library.tracks',
                    ],
                    [
                        'key' => 'library.likes',
                        'label' => 'Likes',
                        'icon' => 'heart',
                        'route' => 'library.likes',
                    ],
                    [
                        'key' => 'library.playlists',
                        'label' => 'Playlists',
                        'icon' => 'rectangle-stack',
                        'route' => 'library.playlists',
                    ],
                ],
            ],
            // Repository and Documentation were removed in
            // a follow-up to c0bd78c -- the in-app SoundCloud
            // MVP doesn't need external links to the
            // upstream starter kit / Laravel docs, and the
            // header is now leaner (just Stream / Upload /
            // Library / Search / My profile). Add them back
            // here if a future feature needs them.
        ];
    }

    /**
     * Look up a single item by its key. Useful for tests and for
     * the rare Blade context that needs a specific entry (e.g.
     * the mobile sidebar renders "My profile" inline, not from
     * this spec -- but a feature flag could pull it from here).
     *
     * @return array<string, mixed>|null
     */
    public static function find(string $key): ?array
    {
        foreach (self::appItems() as $item) {
            if (($item['key'] ?? null) === $key) {
                return $item;
            }
        }

        return null;
    }
}
