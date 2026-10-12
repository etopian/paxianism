<?php

declare(strict_types=1);

namespace Tests\Unit\Navigation;

use App\Navigation\MainMenu;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Coverage for App\Navigation\MainMenu, the single source of
 * truth for the in-app menu (consumed by both the desktop top
 * navbar and the mobile sidebar in
 * resources/views/layouts/app/header.blade.php).
 *
 * The class is a declarative spec: the Blade template iterates
 * the same array for both render paths. These tests pin the
 * spec shape, the route-resolution contract, and the key
 * set so a refactor that drops an item or points a route at
 * a non-existent name is caught in CI before the user notices.
 */
class MainMenuTest extends TestCase
{
    public function test_app_items_returns_the_expected_keys(): void
    {
        // Pin the canonical key set. The Blade template's
        // @foreach + @continue relies on these keys being
        // stable; renaming one is a breaking change for any
        // caller that calls MainMenu::find().
        $keys = array_column(MainMenu::appItems(), 'key');

        $this->assertSame(
            ['dashboard', 'stream', 'upload', 'library', 'repository', 'documentation'],
            $keys,
        );
    }

    public function test_find_returns_null_for_unknown_key(): void
    {
        $this->assertNull(MainMenu::find('does.not.exist'));
    }

    public function test_find_returns_a_single_item_by_key(): void
    {
        $item = MainMenu::find('upload');

        $this->assertIsArray($item);
        $this->assertSame('upload', $item['key']);
        $this->assertSame('Upload', $item['label']);
        $this->assertSame('arrow-up-tray', $item['icon']);
        $this->assertSame('tracks.upload', $item['route']);
    }

    public function test_library_item_has_three_children(): void
    {
        $library = MainMenu::find('library');
        $this->assertIsArray($library);

        $this->assertArrayHasKey('children', $library);
        $this->assertCount(3, $library['children']);

        $childKeys = array_column($library['children'], 'key');
        $this->assertSame(
            ['library.tracks', 'library.likes', 'library.playlists'],
            $childKeys,
        );
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    public static function everyLeafRouteProvider(): array
    {
        $cases = [];
        foreach (MainMenu::appItems() as $item) {
            // Parent items with children may have a null route
            // (the dropdown trigger is a label, not a link).
            // External items have a URL, not a route name.
            // Skip them; we only check leaf items that point
            // at Laravel routes.
            if (! empty($item['children']) || ! empty($item['external'])) {
                continue;
            }
            $cases[] = [$item['key'], $item['route']];
            if (! empty($item['routes'])) {
                foreach ($item['routes'] as $altRoute) {
                    $cases[] = [$item['key'].' (alt)', $altRoute];
                }
            }
        }
        foreach (MainMenu::find('library')['children'] as $child) {
            $cases[] = [$child['key'], $child['route']];
        }

        return $cases;
    }

    /**
     * Every `route` field on a leaf item (and every entry in
     * `routes`) must resolve to a real Laravel route. A typo
     * here would 500 the entire header on every page, so the
     * check is exhaustive across every item.
     */
    #[DataProvider('everyLeafRouteProvider')]
    public function test_every_leaf_route_resolves(string $key, string $routeName): void
    {
        $this->assertTrue(
            Route::has($routeName),
            "MainMenu item '{$key}' references unknown route '{$routeName}'. ".
            'Either add the route to routes/web.php / routes/settings.php, or fix the typo in app/Navigation/MainMenu.php.',
        );
    }

    public function test_every_leaf_item_has_either_route_or_external(): void
    {
        // Defensive: any item that has neither a `route` nor an
        // `external` URL nor a `children` list would render as a
        // no-op (the @continue in the template skips it), which
        // is almost certainly a bug -- every menu entry should
        // go somewhere. The current spec has none of these;
        // this test prevents a future spec from introducing one
        // by accident.
        foreach (MainMenu::appItems() as $item) {
            $hasLink = ! empty($item['route'])
                || ! empty($item['external'])
                || ! empty($item['children']);

            $this->assertTrue(
                $hasLink,
                "MainMenu item '{$item['key']}' has no route, no external URL, and no children. It would render as a no-op in the template.",
            );
        }
    }

    public function test_every_item_has_a_unique_key(): void
    {
        // The `key` is what callers (tests, future config
        // lookups) use to address a specific item. Duplicates
        // would make MainMenu::find() return the first match
        // and hide the duplicate -- a footgun.
        $keys = array_column(MainMenu::appItems(), 'key');
        $this->assertSame(
            count($keys),
            count(array_unique($keys)),
            'MainMenu::appItems() must have unique keys per item.',
        );
    }

    public function test_every_item_has_label_and_icon(): void
    {
        // The Blade template renders `__($item['label'])` and
        // passes `$item['icon']` to the Flux component. A
        // missing label renders as the key name (debug-only);
        // a missing icon renders a broken icon. Pin both.
        foreach (MainMenu::appItems() as $item) {
            $this->assertNotEmpty(
                $item['label'] ?? null,
                "MainMenu item '{$item['key']}' is missing its label.",
            );
            $this->assertNotEmpty(
                $item['icon'] ?? null,
                "MainMenu item '{$item['key']}' is missing its icon.",
            );
        }

        foreach (MainMenu::find('library')['children'] as $child) {
            $this->assertNotEmpty(
                $child['label'] ?? null,
                "MainMenu child '{$child['key']}' is missing its label.",
            );
            $this->assertNotEmpty(
                $child['icon'] ?? null,
                "MainMenu child '{$child['key']}' is missing its icon.",
            );
        }
    }
}
