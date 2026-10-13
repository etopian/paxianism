<?php

declare(strict_types=1);

namespace Tests\Feature\Layout;

use App\Livewire\Library\Likes;
use App\Livewire\Library\Tracks;
use App\Livewire\Notifications\Index as NotificationsIndex;
use App\Livewire\Playlists\Edit as PlaylistsEdit;
use App\Livewire\Playlists\Index as PlaylistsIndex;
use App\Livewire\Playlists\Show as PlaylistsShow;
use App\Livewire\Profiles\Show as ProfilesShow;
use App\Livewire\Search\Index as SearchIndex;
use App\Livewire\Tags\Show as TagsShow;
use App\Livewire\Tracks\Show as TracksShow;
use App\Livewire\Tracks\Upload as TracksUpload;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Pins the fixed-width contract for every page in the app.
 *
 * The user asked: "make all fixed width pages this size with
 * responsiveness" (where "this size" = 1240 px, the
 * user-specified value we landed on for the track page).
 *
 * Every page-level Livewire component MUST use
 * `mx-auto w-full max-w-[1240px]` on its root element so:
 *   - The page is fluid (full-width) on mobile and tablet
 *     (`w-full` makes the div fill the parent container).
 *   - The page is centered (`mx-auto`) and capped at 1240 px
 *     (`max-w-[1240px]`) on wide viewports.
 *   - Every page reads at the same width, so the app feels
 *     consistent across screens.
 *
 * The `w-full` is technically redundant (a `<div>` is
 * block-level by default), but we include it explicitly to
 * document the responsiveness intent. A future refactor that
 * drops `w-full` (e.g. to add a nested fixed-width sidebar)
 * would still pass this test, but would also fail visual
 * review -- the explicit `w-full` is the canary.
 *
 * The auth layouts (`layouts/auth/*`) are NOT included here
 * because they're intentionally narrow (sm/md widths) for
 * login / register / password-reset forms. The landing
 * layout's main container is pinned separately in
 * `test_landing_layout_uses_1240px_max_width` below.
 */
final class FixedWidthTest extends TestCase
{
    /**
     * Every page-level Livewire component and the
     * max-width it MUST use on its root element.
     *
     * @return array<string, array{class-string}>
     */
    public static function fixedWidthPages(): array
    {
        return [
            'tracks.show' => [TracksShow::class],
            'tracks.upload' => [TracksUpload::class],
            'profiles.show' => [ProfilesShow::class],
            'playlists.show' => [PlaylistsShow::class],
            'playlists.edit' => [PlaylistsEdit::class],
            'playlists.index' => [PlaylistsIndex::class],
            'library.tracks' => [Tracks::class],
            'library.likes' => [Likes::class],
            'search.index' => [SearchIndex::class],
            'tags.show' => [TagsShow::class],
            'notifications.index' => [NotificationsIndex::class],
        ];
    }

    #[DataProvider('fixedWidthPages')]
    public function test_page_uses_1240px_max_width_with_responsiveness(string $componentClass): void
    {
        // We can't always render every page with a real
        // track / user / etc. (some pages need specific
        // route-bound parameters), so we just check the
        // Blade view source for the required class string.
        // This is a "structural" test: it pins that the
        // root element has the right Tailwind classes,
        // not that the rendered HTML is correct.
        //
        // For the track page, we ALSO do a rendered-HTML
        // check in `test_track_page_uses_fixed_max_width_like_other_pages`
        // (in TrackPageHeroTest) so the structural and
        // rendered contracts are both pinned.
        $viewPath = $this->resolveViewPath($componentClass);
        $this->assertNotNull($viewPath, "Could not resolve view path for {$componentClass}");

        $contents = file_get_contents($viewPath);
        $this->assertNotFalse($contents, "Could not read view file for {$componentClass}");

        // The FIRST occurrence of a class string with
        // `mx-auto` in the view should be on the root
        // element and should use `max-w-[1240px]` with
        // `w-full` for responsiveness.
        //
        // We use a regex to find the first `mx-auto ...`
        // class string and assert it contains the required
        // classes. This is more robust than checking the
        // first `<div class="...">` because some views
        // may have wrapper divs before the main content
        // div.
        $this->assertMatchesRegularExpression(
            '/class="[^"]*mx-auto[^"]*w-full[^"]*max-w-\[1240px\][^"]*"/',
            $contents,
            "{$componentClass} must use `mx-auto w-full max-w-[1240px]` on its root element for a fixed 1240 px width with responsiveness (fluid below 1240 px on mobile/tablet, capped at 1240 px on wide viewports)",
        );
    }

    /**
     * Resolve the Blade view file path for a Livewire
     * component class by reading its `render()` method's
     * source and extracting the `view('...')` argument.
     *
     * This is a "structural" lookup: we don't render the
     * component (which would need route-bound parameters
     * like a Track, User, or Playlist). We just parse the
     * PHP source to find the view name, then map it to a
     * file path under `resources/views/`.
     */
    private function resolveViewPath(string $componentClass): ?string
    {
        $reflection = new \ReflectionClass($componentClass);
        $renderMethod = $reflection->getMethod('render');
        $startLine = $renderMethod->getStartLine();
        $endLine = $renderMethod->getEndLine();
        $source = file($renderMethod->getFileName());

        $renderSource = implode('', array_slice($source, $startLine - 1, $endLine - $startLine + 1));

        // Match `return view('livewire.foo.bar', [...]);`
        // or `return view('livewire.foo.bar');` (the latter
        // is the no-data-args form some components use).
        // The pattern stops at the first quote after `view(`,
        // not at the closing `)`, because most components
        // pass a data array as the second argument.
        if (preg_match("/return\s+view\(['\"]([^'\"]+)['\"]/", $renderSource, $matches) !== 1) {
            return null;
        }

        $viewName = $matches[1];
        $viewFile = base_path('resources/views/'.str_replace('.', '/', $viewName).'.blade.php');

        return is_file($viewFile) ? $viewFile : null;
    }

    public function test_landing_layout_uses_1240px_max_width(): void
    {
        // The landing layout (`layouts.landing`) is used
        // by the public-facing pages (stream, profiles,
        // search, tags, playlists.show). Its main
        // container MUST use the same 1240 px cap so the
        // public pages have a consistent width with the
        // authed pages.
        //
        // We check the Blade source (not the rendered
        // HTML) because the landing layout is a layout,
        // not a Livewire component, and rendering it
        // requires a full page request.
        $landing = file_get_contents(
            base_path('resources/views/layouts/landing.blade.php'),
        );
        $this->assertNotFalse($landing);

        // Both the header and the main MUST use
        // `max-w-[1240px]` (not the old `max-w-7xl` /
        // 1280 px) so the public pages match the
        // authed pages' width.
        $this->assertStringContainsString(
            'max-w-[1240px]',
            $landing,
            'Landing layout must use `max-w-[1240px]` on both the header and the main container (1240 px cap matches the authed pages, not the old 1280 px `max-w-7xl`)',
        );

        // Negative assertion: the old `max-w-7xl` must
        // be GONE so a future refactor that re-introduces
        // it (e.g. someone thinks "1280 px is close
        // enough") fails this test.
        $this->assertStringNotContainsString(
            'max-w-7xl',
            $landing,
            'Landing layout must NOT use the old `max-w-7xl` (1280 px); the new contract is `max-w-[1240px]`',
        );
    }

    public function test_dark_mode_body_background_is_191919(): void
    {
        // The user asked: "make the
        // background in dark mode
        // darker. around #191919"
        //
        // The body background in dark
        // mode MUST be exactly
        // #191919 (rgb 25, 25, 25) so
        // the page reads as a deep,
        // neutral dark surface (not
        // the slightly-purple-tinted
        // `zinc-900` #171717 Tailwind
        // ships with, and not the
        // lighter `zinc-800` #262626
        // the app layout was using).
        //
        // We use the arbitrary value
        // `bg-[#191919]` rather than
        // updating the Tailwind
        // `zinc-900` token globally
        // because the change is
        // scoped to the body
        // background only — text
        // colors, borders, and card
        // surfaces should keep their
        // current zinc shades to
        // maintain visual hierarchy
        // (cards on a #191919 body
        // still need to be slightly
        // lighter to stand out).
        //
        // Both layouts that wrap
        // page-level Livewire
        // components MUST use the
        // same dark body background
        // so the app feels consistent
        // across authed and public
        // pages.
        $layouts = [
            'resources/views/layouts/landing.blade.php' => 'Landing layout (public pages: stream, profiles, search, tags, playlists.show)',
            'resources/views/layouts/app/header.blade.php' => 'App layout (authed pages: library, tracks, playlists, notifications)',
        ];

        foreach ($layouts as $path => $label) {
            $contents = file_get_contents(base_path($path));
            $this->assertNotFalse($contents, "Could not read {$path}");

            // The body MUST use
            // `dark:bg-[#191919]` (the
            // exact value the user
            // asked for). We extract
            // the `<body>` tag's class
            // attribute specifically
            // (not the whole file)
            // because the layouts also
            // use lighter zinc shades
            // for hover states, input
            // backgrounds, and card
            // surfaces — those should
            // stay (they maintain
            // visual hierarchy on a
            // #191919 body).
            $bodyClass = $this->extractBodyClass($contents);
            $this->assertNotNull($bodyClass, "{$label} must have a <body> tag with a class attribute");

            $this->assertStringContainsString(
                'dark:bg-[#191919]',
                $bodyClass,
                "{$label} <body> must use `dark:bg-[#191919]` (the user-specified dark mode background color; the old `dark:bg-zinc-900` / `dark:bg-zinc-800` are too light or too purple-tinted)",
            );

            // The old lighter shades
            // MUST be GONE from the
            // body so a future refactor
            // that reverts to them
            // (e.g. someone thinks
            // "zinc-800 is close enough")
            // fails this test. We only
            // check the body element
            // because the rest of the
            // layout intentionally uses
            // lighter zinc shades for
            // hover states, inputs,
            // cards, etc.
            $this->assertStringNotContainsString(
                'dark:bg-zinc-800',
                $bodyClass,
                "{$label} <body> must NOT use `dark:bg-zinc-800` (#262626, too light); the new contract is `dark:bg-[#191919]`",
            );
        }
    }

    /**
     * Extract the class attribute of the first `<body>` tag
     * in a layout file. Returns the class string (e.g.
     * "min-h-screen bg-white dark:bg-[#191919]") or null
     * if the file has no `<body>` tag.
     */
    private function extractBodyClass(string $contents): ?string
    {
        if (preg_match('/<body\s+class="([^"]*)"/', $contents, $matches) !== 1) {
            return null;
        }

        return $matches[1];
    }
}
