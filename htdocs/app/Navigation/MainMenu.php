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
 *   placement        string  Where the item lives in the header.
 *                           'primary' items are always visible
 *                           in the bar; 'overflow' items are
 *                           moved into the "More" popup. See
 *                           MainMenu::primaryItems() and
 *                           MainMenu::overflowItems().
 *   authed           bool    When true the item is only rendered
 *                           for signed-in users. Defaults to false.
 *   guest            bool    When true the item is only rendered
 *                           for GUESTS (the counterpart of
 *                           `authed`). Defaults to false. A page
 *                           that lives in BOTH surfaces needs two
 *                           entries: one with `guest` (the bar) and
 *                           one with `authed` (the popup) -- the
 *                           keys have to differ.
 *   route            string  Laravel route name. The Blade template
 *                           calls route($item['route']) to render
 *                           the href. Omit for placeholder / non-
 *                           linked items (e.g. the disabled Search
 *                           entry, which currently has no route).
 *   persona          bool    When true the item points at the
 *                           ACTIVE persona's own page, so its href
 *                           needs that persona (its slug). The
 *                           entry is skipped when the account has
 *                           no active persona.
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
 * The header is ONE component
 * (`resources/views/components/app-header.blade.php`) shared by
 * the public landing layout and the in-app layout. It renders the
 * `primary` items inline and puts the `overflow` items into a
 * "More" popup, so the most-used destinations stay one click away
 * and the long tail does not crowd the bar.
 */
final class MainMenu
{
    /**
     * Always-visible items in the header bar.
     */
    public const PLACEMENT_PRIMARY = 'primary';

    /**
     * Items moved into the header's "More" popup.
     */
    public const PLACEMENT_OVERFLOW = 'overflow';

    /**
     * @return list<array<string, mixed>>
     */
    public static function appItems(): array
    {
        // The ORDER of this list is the ORDER of the header bar
        // (the `primary` items render in this sequence, then the
        // `overflow` items follow in the popup). The two browse
        // destinations come first and the primary ACTION (Upload)
        // comes last, so the bar reads left-to-right as
        // "look around -> make something".
        return [
            [
                'key' => 'stream',
                'label' => 'Stream',
                'icon' => 'musical-note',
                'route' => 'stream.index',
                'placement' => self::PLACEMENT_PRIMARY,
                // The front page (`/`) is a page of its own now
                // (the curated list of promoted tracks), so the
                // bar's "Stream" item is active on the stream
                // only.
                'routes' => ['stream.index'],
            ],
            [
                'key' => 'communities',
                'label' => 'Communities',
                'icon' => 'user-group',
                'route' => 'communities.discover',
                'placement' => self::PLACEMENT_PRIMARY,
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
                'key' => 'services',
                'label' => 'Services',
                'icon' => 'briefcase',
                'route' => 'services.index',
                'placement' => self::PLACEMENT_PRIMARY,
                // Active on the services directory and
                // on a service's own page, so the bar
                // item stays highlighted while the
                // user browses the section.
                'routes' => ['services.index', 'services.show', 'services.create', 'services.edit'],
            ],
            [
                'key' => 'research',
                'label' => 'Research',
                'icon' => 'academic-cap',
                'route' => 'research.index',
                'placement' => self::PLACEMENT_PRIMARY,
                // The scholarly publishing engine. It is open
                // access, so it is in the bar for GUESTS as well
                // -- a visitor may read an article without an
                // account.
                'routes' => ['research.index', 'research.show'],
            ],
            [
                'key' => 'features',
                'label' => 'Features',
                'icon' => 'bolt',
                'route' => 'features.show',
                // The feature tour is the marketing page: it is
                // written for the visitor who is deciding whether
                // to join, so it sits in the bar for GUESTS, right
                // before About -- "what is this" comes before
                // "what do we believe".
                'placement' => self::PLACEMENT_PRIMARY,
                'guest' => true,
            ],
            [
                'key' => 'pricing',
                'label' => 'Pricing',
                'icon' => 'banknotes',
                'route' => 'pricing.show',
                // The plans answer "what does it cost" -- the
                // question a visitor asks right after "what is
                // this" (Features) and before the mission (About),
                // so it sits in the bar between the two.
                'placement' => self::PLACEMENT_PRIMARY,
                'guest' => true,
            ],
            [
                'key' => 'about',
                'label' => 'About',
                'icon' => 'information-circle',
                'route' => 'about',
                // The mission statement is written for the visitor
                // who has NOT signed in yet, so it lives in the bar
                // for guests -- it is the one destination a guest
                // has besides Stream and Communities.
                'placement' => self::PLACEMENT_PRIMARY,
                'guest' => true,
            ],
            [
                'key' => 'install',
                'label' => 'Add the app',
                'icon' => 'device-phone-mobile',
                'route' => 'install.show',
                // The install walkthrough is written for someone
                // HOLDING their phone -- most often a visitor who
                // has not signed in yet, so it sits in the bar
                // next to About for guests.
                'placement' => self::PLACEMENT_PRIMARY,
                'guest' => true,
            ],
            [
                'key' => 'upload',
                'label' => 'Upload',
                'icon' => 'arrow-up-tray',
                'route' => 'tracks.upload',
                'placement' => self::PLACEMENT_PRIMARY,
                'authed' => true,
            ],
            [
                'key' => 'dashboard',
                'label' => 'Dashboard',
                'icon' => 'layout-grid',
                'route' => 'dashboard',
                // The dashboard is the team-scoped landing page. It
                // is not where most people spend their time, so it
                // lives in the overflow popup rather than taking a
                // permanent slot in the bar.
                'placement' => self::PLACEMENT_OVERFLOW,
                'authed' => true,
            ],
            [
                'key' => 'library',
                'label' => 'Library',
                'icon' => 'rectangle-stack',
                'route' => null,
                // The library is three pages (Tracks / Likes /
                // Playlists). Folding it into one dropdown inside
                // the overflow popup keeps the bar readable while
                // leaving every page one click away.
                'placement' => self::PLACEMENT_OVERFLOW,
                'authed' => true,
                'children' => [
                    [
                        'key' => 'library.tracks',
                        'label' => 'Tracks',
                        'icon' => 'queue-list',
                        'route' => 'library.tracks',
                        'placement' => self::PLACEMENT_OVERFLOW,
                    ],
                    [
                        'key' => 'library.likes',
                        'label' => 'Likes',
                        'icon' => 'heart',
                        'route' => 'library.likes',
                        'placement' => self::PLACEMENT_OVERFLOW,
                    ],
                    [
                        'key' => 'library.playlists',
                        'label' => 'Playlists',
                        'icon' => 'rectangle-stack',
                        'route' => 'library.playlists',
                        'placement' => self::PLACEMENT_OVERFLOW,
                    ],
                ],
            ],
            [
                'key' => 'about.account',
                'label' => 'About',
                'icon' => 'information-circle',
                'route' => 'about',
                // A signed-in user finds the mission statement in
                // the "More" popup: the bar is for the
                // destinations people use while they browse, and
                // the About page is read once, not lived in.
                'placement' => self::PLACEMENT_OVERFLOW,
                'authed' => true,
            ],
            [
                'key' => 'features.account',
                'label' => 'Features',
                'icon' => 'bolt',
                'route' => 'features.show',
                // The signed-in counterpart of the guest's bar
                // entry: same page, second surface (the keys have
                // to differ -- see the class docblock).
                'placement' => self::PLACEMENT_OVERFLOW,
                'authed' => true,
            ],
            [
                'key' => 'pricing.account',
                'label' => 'Pricing',
                'icon' => 'banknotes',
                'route' => 'pricing.show',
                // The signed-in counterpart of the guest's bar
                // entry: same page, second surface (the keys have
                // to differ -- see the class docblock).
                'placement' => self::PLACEMENT_OVERFLOW,
                'authed' => true,
            ],
            [
                'key' => 'install.account',
                'label' => 'Add the app',
                'icon' => 'device-phone-mobile',
                'route' => 'install.show',
                // The signed-in counterpart of the guest's bar
                // entry: same page, second surface (the keys have
                // to differ -- see the class docblock).
                'placement' => self::PLACEMENT_OVERFLOW,
                'authed' => true,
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
     * The items that are always visible in the header bar.
     *
     * @return list<array<string, mixed>>
     */
    public static function primaryItems(): array
    {
        return array_values(array_filter(
            self::appItems(),
            fn (array $item): bool => ($item['placement'] ?? self::PLACEMENT_PRIMARY) === self::PLACEMENT_PRIMARY,
        ));
    }

    /**
     * The items that live in the header's "More" popup.
     *
     * @return list<array<string, mixed>>
     */
    public static function overflowItems(): array
    {
        return array_values(array_filter(
            self::appItems(),
            fn (array $item): bool => ($item['placement'] ?? self::PLACEMENT_PRIMARY) === self::PLACEMENT_OVERFLOW,
        ));
    }

    /**
     * Whether an item should be rendered for the current visitor.
     *
     * Items flagged `authed` are hidden from guests, items flagged
     * `guest` are hidden from signed-in users.
     *
     * @param  array<string, mixed>  $item
     */
    public static function isVisibleTo(array $item, bool $authenticated): bool
    {
        if ($item['authed'] ?? false) {
            return $authenticated;
        }

        if ($item['guest'] ?? false) {
            return ! $authenticated;
        }

        return true;
    }

    /**
     * Whether the item's route points at the ACTIVE persona's own
     * page.
     *
     * Such an item needs the persona to build its href (the route
     * is `/p/{persona:slug}`), and it is skipped when the account
     * has no active persona.
     *
     * @param  array<string, mixed>  $item
     */
    public static function needsActivePersona(array $item): bool
    {
        return (bool) ($item['persona'] ?? false);
    }

    /**
     * Whether the given item matches the current request.
     *
     * @param  array<string, mixed>  $item
     */
    public static function isCurrent(array $item): bool
    {
        if (! empty($item['routes'])) {
            return request()->routeIs(...$item['routes']);
        }

        if (! empty($item['route'])) {
            return request()->routeIs($item['route']);
        }

        return false;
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
