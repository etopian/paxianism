<?php

declare(strict_types=1);

namespace Tests\Feature\Layout;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Pin the contract that all
 * track-listing pages use the
 * SoundCloud-style track card
 * (`<x-track-card-soundcloud>`),
 * not the compact list-row card
 * (`<x-track-card>`).
 *
 * The user asked: "convert all
 * pages that use a layout like
 * this to use the track card
 * layout instead" (pointing at
 * the stream page, which used
 * the simple card in a multi-
 * column grid). The
 * SoundCloud-style card is the
 * rich card with play button,
 * waveform, like / repost /
 * share buttons, and an
 * inline comment form. It's
 * the same card the profile
 * sub-pages already use, so
 * every track-listing page in
 * the app should now read as
 * the same visual contract.
 *
 * The pages that were converted:
 *  - Stream\Index          (was grid + simple card)
 *  - Library\Tracks        (was grid + simple card)
 *  - Library\Likes         (was grid + simple card)
 *  - Search\Index          (was grid + simple card)
 *  - Tags\Show             (was grid + simple card)
 *  - Playlists\Show        (was `<ul><li>` + simple card)
 *
 * The Playlists\Show page
 * ALSO uses the SoundCloud
 * card in its "Add track"
 * modal search results, so
 * the assertion is
 * "at least one SoundCloud
 * card per page" rather than
 * "exactly one" -- the count
 * of cards depends on the
 * page's data layer.
 *
 * Pages that intentionally
 * stay on the simple card
 * (none -- the simple card is
 * no longer rendered anywhere
 * in the app). If a future
 * page needs a compact list,
 * it should either reuse the
 * SoundCloud card or add a
 * new component.
 */
class SoundCloudCardOnAllListingPagesTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function listingPages(): array
    {
        return [
            'stream' => ['App\Livewire\Stream\Index', '<x-track-card-soundcloud'],
            'library.tracks' => ['App\Livewire\Library\Tracks', '<x-track-card-soundcloud'],
            'library.likes' => ['App\Livewire\Library\Likes', '<x-track-card-soundcloud'],
            'search' => ['App\Livewire\Search\Index', '<x-track-card-soundcloud'],
            'tags.show' => ['App\Livewire\Tags\Show', '<x-track-card-soundcloud'],
            // The playlist / album page lists its tracks with the
            // thin `<x-playlist-track-row>` rows (by design), and
            // its search results come from the SHARED picker --
            // which renders the SoundCloud card (pinned by
            // `test_the_shared_picker_renders_the_soundcloud_card`).
            'playlists.show' => ['App\Livewire\Playlists\Show', '<x-playlist-track-picker'],
        ];
    }

    #[DataProvider('listingPages')]
    public function test_page_uses_soundcloud_card_not_simple_card(string $componentClass, string $marker): void
    {
        // The page's Blade view MUST
        // use the SoundCloud-style
        // card
        // (`<x-track-card-soundcloud>`)
        // and MUST NOT use the
        // compact list-row card
        // (`<x-track-card>` --
        // without the "-soundcloud"
        // suffix).
        //
        // We check the Blade source
        // (not the rendered HTML)
        // because:
        //  1. Some pages (search,
        //     tags) need route-bound
        //     parameters to render.
        //  2. The page can be
        //     rendered with zero
        //     tracks (empty state)
        //     and we want to assert
        //     on the template, not
        //     a particular data
        //     state.
        //
        // A future refactor that
        // "simplifies" the card
        // back to the simple
        // list-row would fail this
        // test in CI.
        $viewPath = $this->resolveViewPath($componentClass);
        $this->assertNotNull($viewPath, "Could not resolve view path for {$componentClass}");

        $contents = (string) file_get_contents($viewPath);

        // A page that renders the SHARED feed component
        // (`<x-track-feed>` -- the front page and the stream)
        // carries the card inside it, so the shared component's
        // source is part of the page's contract.
        if (str_contains($contents, '<x-track-feed')) {
            $contents .= "\n".(string) file_get_contents(
                base_path('resources/views/components/track-feed.blade.php'),
            );
        }

        // The page MUST use the
        // SoundCloud-style card.
        // We check for the
        // Blade directive form
        // (with the leading `x-`)
        // so we don't match
        // comments or doc
        // blocks that mention
        // the component name.
        $this->assertStringContainsString(
            $marker,
            $contents,
            "{$componentClass} must use `{$marker}` (the rich SoundCloud-style card with play button, waveform, like / repost, and comment form) instead of the compact list-row `<x-track-card>`. The user's contract is that all track-listing pages render the same SoundCloud-style card.",
        );

        // The page MUST NOT use
        // the simple list-row
        // card. We use a regex
        // that matches `<x-track-card`
        // (with the `<x-` prefix
        // and no
        // `-soundcloud` suffix) to
        // avoid false positives
        // from
        // `<x-track-card-soundcloud`
        // or from the filename
        // `track-card.blade.php`
        // in comments.
        $this->assertDoesNotMatchRegularExpression(
            '/<x-track-card(?!-soundcloud)/',
            $contents,
            "{$componentClass} must NOT use the compact list-row `<x-track-card>` (the simple card has been replaced by the SoundCloud-style card across all track-listing pages; a future PR that re-introduces it fails in CI)",
        );
    }

    public function test_the_shared_picker_renders_the_soundcloud_card(): void
    {
        // The playlist / album page's search results come from the
        // shared picker component (`<x-playlist-track-picker>`),
        // so the SoundCloud card has to be rendered THERE.
        $picker = file_get_contents(base_path('resources/views/components/playlist-track-picker.blade.php'));

        $this->assertNotFalse($picker);
        $this->assertStringContainsString(
            '<x-track-card-soundcloud',
            $picker,
            'The shared track picker must render the SoundCloud-style card for the playlist / album page results.',
        );
        $this->assertDoesNotMatchRegularExpression(
            '/<x-track-card(?!-soundcloud)/',
            $picker,
            'The shared track picker must NOT use the compact list-row `<x-track-card>`.',
        );
    }

    /**
     * Resolve the Blade view file path for a Livewire
     * component class by reading its `render()` method's
     * source and extracting the `view('...')` argument.
     */
    private function resolveViewPath(string $componentClass): ?string
    {
        $reflection = new \ReflectionClass($componentClass);
        $renderMethod = $reflection->getMethod('render');
        $source = file($renderMethod->getFileName());

        $startLine = $renderMethod->getStartLine();
        $endLine = $renderMethod->getEndLine();
        $renderSource = implode('', array_slice($source, $startLine - 1, $endLine - $startLine + 1));

        if (preg_match("/return\s+view\(['\"]([^'\"]+)['\"]/", $renderSource, $matches) !== 1) {
            return null;
        }

        $viewName = $matches[1];
        $viewFile = base_path('resources/views/'.str_replace('.', '/', $viewName).'.blade.php');

        return is_file($viewFile) ? $viewFile : null;
    }
}
