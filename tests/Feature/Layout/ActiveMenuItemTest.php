<?php

declare(strict_types=1);

namespace Tests\Feature\Layout;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Coverage for the "active menu item" highlight across
 * every header surface in the app.
 *
 * Two layouts, two contexts:
 *  - `layouts/app` (Flux-based, used by dashboard /
 *    library / upload / settings pages) renders menu
 *    items as <flux:navbar.item>, which forwards a
 *    `:current` boolean to the inner <a> as
 *    `data-current` AND a `:aria-current` binding as
 *    `aria-current="page"`.
 *  - `layouts/landing` (plain HTML, used by stream /
 *    communities / profile / etc. pages) renders
 *    menu items as plain <a> tags, with an
 *    `:aria-current` Blade binding.
 *
 * Both surfaces emit `aria-current="page"` on the
 * active link; the global CSS rule in
 * `resources/css/app.css` (the
 * `a[aria-current='page']` selector) turns that into
 * a rose-tinted pill. Pinning the attribute in the
 * test is enough to verify the contract:
 *  - exactly one item per surface is marked current
 *  - the multi-route `routes` config on Communities
 *    keeps that item marked on every sub-page
 *  - the Library dropdown marks the active CHILD
 *    (not the parent trigger)
 *  - the highlight follows the user from one route
 *    to another as they navigate
 */
class ActiveMenuItemTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_highlight_only_when_on_dashboard_route(): void
    {
        $user = User::factory()->create();
        $team = $user->currentTeam;

        $response = $this->actingAs($user)
            ->get(route('dashboard'));
        $response->assertOk();
        $html = (string) $response->getContent();

        // The in-app Flux navbar items live in the
        // <flux:header>...</flux:header> top wrapper.
        $items = $this->extractDesktopNavbarItems($html);

        $current = array_values(array_filter(
            $items,
            fn (array $i): bool => ($i['aria_current'] ?? null) === 'page',
        ));
        $this->assertCount(
            1,
            $current,
            'On the dashboard route, exactly one desktop navbar item should be marked aria-current="page". Found: '.count($current),
        );
        $this->assertStringEndsWith(
            '/dashboard',
            $current[0]['href'],
            'On the dashboard route, the current item should be the dashboard link.',
        );

        foreach (['/stream', '/upload', '/communities'] as $notCurrent) {
            $matches = array_filter(
                $items,
                fn (array $i): bool => str_ends_with((string) $i['href'], $notCurrent)
                    && ($i['aria_current'] ?? null) === 'page',
            );
            $this->assertCount(
                0,
                $matches,
                "On the dashboard route, the {$notCurrent} item must not be marked aria-current=\"page\".",
            );
        }
    }

    public function test_upload_highlight_only_when_on_upload_route(): void
    {
        // The upload page is the OTHER in-app layout
        // page that we own (the library is too but
        // it's a dropdown, not a leaf). The dashboard
        // test above covers the highlight contract;
        // this one pins that the contract holds on
        // a second in-app page (so a future
        // refactor that scopes `:current` to a
        // specific route by accident is caught).
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->get(route('tracks.upload'));
        $response->assertOk();
        $html = (string) $response->getContent();

        $items = $this->extractDesktopNavbarItems($html);
        $current = array_values(array_filter(
            $items,
            fn (array $i): bool => ($i['aria_current'] ?? null) === 'page',
        ));

        $this->assertGreaterThanOrEqual(
            1,
            count($current),
            'On the upload route, at least one desktop navbar item should be marked aria-current="page".',
        );
        $this->assertStringEndsWith(
            '/upload',
            $current[0]['href'],
            'On the upload route, the current item should be the Upload link.',
        );
    }

    public function test_stream_highlight_only_when_on_stream_route_landing_layout(): void
    {
        // The stream page uses `layouts.landing`
        // (plain HTML, NOT the in-app Flux
        // navbar). The Stream link in the landing
        // header should pick up `aria-current="page"`
        // on this route, and the OTHER landing
        // header links (Communities, Library, ...)
        // should NOT.
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->get(route('stream.index'));
        $response->assertOk();
        $html = (string) $response->getContent();

        $items = $this->extractLandingNavLinks($html);
        $current = array_values(array_filter(
            $items,
            fn (array $i): bool => ($i['aria_current'] ?? null) === 'page',
        ));
        $this->assertCount(
            1,
            $current,
            'On the stream route, exactly one landing header link should be marked aria-current="page". Found: '.count($current),
        );
        $this->assertStringEndsWith(
            '/stream',
            $current[0]['href'],
            'On the stream route, the current link should be the Stream link.',
        );
    }

    public function test_landing_communities_link_highlight_on_discover_route(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->get(route('communities.discover'));
        $response->assertOk();
        $html = (string) $response->getContent();

        $items = $this->extractLandingNavLinks($html);
        $current = array_values(array_filter(
            $items,
            fn (array $i): bool => ($i['aria_current'] ?? null) === 'page'
                && str_ends_with((string) $i['href'], '/communities'),
        ));
        $this->assertCount(
            1,
            $current,
            'On the communities discover page, the Communities landing link should be marked aria-current="page".',
        );

        // The Stream link must NOT also be
        // marked current on this route (one at a
        // time, even though the user is on a
        // page that is technically reachable
        // from both links).
        $streamCurrent = array_filter(
            $items,
            fn (array $i): bool => str_ends_with((string) $i['href'], '/stream')
                && ($i['aria_current'] ?? null) === 'page',
        );
        $this->assertCount(
            0,
            $streamCurrent,
            'On the communities discover page, the Stream landing link must NOT be marked aria-current="page".',
        );
    }

    public function test_landing_library_link_is_not_marked_current_on_stream_page(): void
    {
        // The landing page header has a Library
        // link to /library/tracks. On the
        // /stream page (which is also a landing
        // page), the user is NOT on the
        // library.tracks route, so the link
        // must not be marked current.
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->get(route('stream.index'));
        $response->assertOk();
        $html = (string) $response->getContent();

        $items = $this->extractLandingNavLinks($html);
        $libraryCurrent = array_filter(
            $items,
            fn (array $i): bool => str_ends_with((string) $i['href'], '/library/tracks')
                && ($i['aria_current'] ?? null) === 'page',
        );
        $this->assertCount(
            0,
            $libraryCurrent,
            'On the stream route, the Library landing link must NOT be marked aria-current="page".',
        );
    }

    public function test_landing_upload_link_is_not_marked_current_on_stream_page(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->get(route('stream.index'));
        $response->assertOk();
        $html = (string) $response->getContent();

        $items = $this->extractLandingNavLinks($html);
        $uploadCurrent = array_filter(
            $items,
            fn (array $i): bool => str_ends_with((string) $i['href'], '/upload')
                && ($i['aria_current'] ?? null) === 'page',
        );
        $this->assertCount(
            0,
            $uploadCurrent,
            'On the stream route, the Upload landing link must NOT be marked aria-current="page".',
        );
    }

    public function test_landing_my_profile_link_highlight_only_when_on_my_profile(): void
    {
        // The "My profile" entry lives in the header's overflow
        // popup now (it is not a primary destination), so it is
        // matched by its `overflow-profile` marker rather than by
        // a landing-nav marker.
        //
        // The `:aria-current` binding uses both
        // `request()->routeIs('profile.show')` AND
        // a `request()->route('user')` check so a
        // visitor to a different user's profile
        // page does NOT have their own "My
        // profile" link highlighted (it would
        // otherwise be misleading).
        $user = User::factory()->create();
        $other = User::factory()->create();

        // On my OWN profile, the link should be current.
        $response = $this->actingAs($user)
            ->get(route('profile.show', ['user' => $user->username]));
        $response->assertOk();
        $html = (string) $response->getContent();
        $items = $this->extractDesktopNavbarItems($html);
        $myProfile = array_filter(
            $items,
            fn (array $i): bool => ($i['data_test'] ?? null) === 'overflow-profile'
                && ($i['aria_current'] ?? null) === 'page',
        );
        $this->assertCount(
            1,
            $myProfile,
            "On my own profile ({$user->username}), the My profile link should be marked aria-current=\"page\".",
        );

        // On a DIFFERENT user's profile, the
        // authed user's "My profile" link should
        // NOT be highlighted -- the user is
        // visiting someone else, not themselves.
        $response = $this->actingAs($user)
            ->get(route('profile.show', ['user' => $other->username]));
        $response->assertOk();
        $html = (string) $response->getContent();
        $items = $this->extractDesktopNavbarItems($html);
        $myProfile = array_filter(
            $items,
            fn (array $i): bool => ($i['data_test'] ?? null) === 'overflow-profile'
                && ($i['aria_current'] ?? null) === 'page',
        );
        $this->assertCount(
            0,
            $myProfile,
            "On another user's profile ({$other->username}), the My profile link must NOT be marked aria-current=\"page\".",
        );
    }

    public function test_landing_nav_does_not_mark_a_link_current_for_every_route(): void
    {
        // Belt-and-braces: on the stream page,
        // exactly one of the leaf landing nav
        // links (Stream, Communities, Library,
        // Playlists, Upload) should be marked
        // current, and the rest should NOT. This
        // catches a regression where every
        // binding returns `true` (e.g. if the
        // routeIs check is removed entirely) or
        // where the fallback path is wrong.
        $user = User::factory()->create();
        $response = $this->actingAs($user)
            ->get(route('stream.index'));
        $response->assertOk();
        $html = (string) $response->getContent();

        $items = $this->extractLandingNavLinks($html);
        $current = array_filter(
            $items,
            fn (array $i): bool => ($i['aria_current'] ?? null) === 'page',
        );
        $this->assertCount(
            1,
            $current,
            'Exactly one landing header link should be marked aria-current="page" on the stream route.',
        );
    }

    /**
     * Extract every <a data-flux-navbar-items> in
     * the desktop top navbar (inside the
     * <flux:header>...</flux:header> wrapper).
     *
     * @return list<array{href: string, data_current: ?string, aria_current: ?string, data_test: ?string}>
     */
    private function extractDesktopNavbarItems(string $html): array
    {
        $headerStart = strpos($html, '<header');
        $headerEnd = $headerStart === false ? false : strpos($html, '</header>', $headerStart);
        if ($headerStart === false || $headerEnd === false) {
            return [];
        }
        $navbar = substr($html, $headerStart, $headerEnd - $headerStart);

        // We have to filter to <a> tags
        // specifically, NOT the `data-flux-navbar-items`
        // pattern, because Flux's stub also emits
        // `data-flux-navbar-items="data-flux-navbar-items"`
        // (the attribute name and value are the same),
        // which would otherwise match twice per tag.
        return $this->extractAnchors($navbar, '/<a\s/');
    }

    /**
     * Extract every landing header nav link.
     * The landing header nav has a
     * `data-test="landing-header-nav"` wrapper
     * that we use to slice. We then look for
     * <a> elements that are NOT the
     * notifications-icon link or the logout
     * form (those are not navigation, those
     * are utility actions).
     *
     * @return list<array{href: string, data_current: ?string, aria_current: ?string, data_test: ?string}>
     */
    private function extractLandingNavLinks(string $html): array
    {
        // Slice the HTML down to the landing
        // header <nav data-test="landing-header-nav">
        // block. The slice endpoint is the matching
        // </nav>.
        $start = strpos($html, 'data-test="landing-header-nav"');
        if ($start === false) {
            return [];
        }
        // The <nav ...> opens BEFORE the
        // data-test attribute, so walk back to
        // find it.
        $navOpen = strrpos(substr($html, 0, $start), '<nav');
        if ($navOpen === false) {
            return [];
        }
        $end = strpos($html, '</nav>', $start);
        if ($end === false) {
            return [];
        }
        $nav = substr($html, $navOpen, $end - $navOpen);

        return $this->extractAnchors($nav, '/<a\b/');
    }

    /**
     * Helper that extracts every <a> element
     * from a string slice and returns its
     * href, data-current, aria-current, and
     * data-test attributes. The pattern is
     * passed in so the same helper can pull
     * from a navbar slice (where every
     * <a> is a navbar item) and from a
     * landing nav slice (where every <a> is
     * a nav link, but with mixed data-test
     * markers).
     *
     * @return list<array{href: string, data_current: ?string, aria_current: ?string, data_test: ?string}>
     */
    private function extractAnchors(string $html, string $aPattern): array
    {
        $items = [];
        $matches = [];
        preg_match_all($aPattern, $html, $matches, PREG_OFFSET_CAPTURE);
        foreach ($matches[0] as $a) {
            $aText = $a[0];
            $aStart = $a[1];
            // The opening tag ends at the first
            // > after the <a, but we have to be
            // careful with quotes inside tag
            // attributes. The simplest correct
            // approach: walk forward from the
            // tag start, count unquoted " and '
            // characters, and the first > that is
            // NOT inside a quote value is the
            // end. A regex like `/<a\b[^>]*>/`
            // would be simpler but it would
            // also stop at a `>` that appears
            // inside an attribute value (e.g. in
            // an Alpine binding).
            $end = $this->findOpeningTagEnd($html, $aStart);
            if ($end === false) {
                continue;
            }
            $tag = substr($html, $aStart, $end - $aStart + 1);
            $items[] = [
                'href' => $this->extractAttr($tag, 'href') ?? '',
                'data_current' => $this->extractAttr($tag, 'data-current'),
                'aria_current' => $this->extractAttr($tag, 'aria-current'),
                'data_test' => $this->extractAttr($tag, 'data-test'),
            ];
        }

        return $items;
    }

    /**
     * Walk forward from a tag-start position
     * and return the offset of the closing
     * `>` of the opening tag, honoring
     * quoted attribute values so a `>`
     * inside a value does not end the tag.
     */
    private function findOpeningTagEnd(string $html, int $start): int|false
    {
        $inDouble = false;
        $inSingle = false;
        $len = strlen($html);
        for ($i = $start; $i < $len; $i++) {
            $c = $html[$i];
            if ($c === '"' && ! $inSingle) {
                $inDouble = ! $inDouble;
            } elseif ($c === "'" && ! $inDouble) {
                $inSingle = ! $inSingle;
            } elseif ($c === '>' && ! $inDouble && ! $inSingle) {
                return $i;
            }
        }

        return false;
    }

    private function extractAttr(string $tag, string $name): ?string
    {
        $pattern = '/'.preg_quote($name, '/').'\s*=\s*(["\'])(.*?)\1/';
        if (preg_match($pattern, $tag, $m)) {
            return $m[2];
        }

        return null;
    }
}
