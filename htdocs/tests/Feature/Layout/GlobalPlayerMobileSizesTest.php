<?php

declare(strict_types=1);

namespace Tests\Feature\Layout;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GlobalPlayerMobileSizesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The global player bar is 30% bigger below `lg` -- the same
     * mobile scaling the header icons, the track-card play button
     * and the track-card footer icons use. The bar is 42 px tall on
     * desktop (h-12) and 54.6 px on mobile (the root font is 14 px,
     * so +30% is 3.9 rem); every control, icon and label inside it
     * follows the same factor and is restored at `lg`.
     *
     * The queue PANEL keeps its own sizes: it is a modal, not the
     * bar, and it already uses the bigger pair (h-7 / h-4).
     */
    public function test_the_player_bar_is_thirty_percent_bigger_on_mobile(): void
    {
        $html = (string) $this->get(route('stream.index'))
            ->assertOk()
            ->getContent();

        // The bar itself: h-12 (42 px) on desktop; on mobile it is
        // a controls-only strip that hugs the 2.275 rem toggle
        // (38.5 px) -- the middle column is hidden below `lg`.
        $this->assertSame(1, substr_count($html, 'flex h-[2.75rem] lg:h-12 max-w-7xl'));

        // The middle column (title, artist, follow, seek bar) is
        // hidden below `lg` -- on a phone the bar is transport
        // controls only.
        $this->assertSame(1, substr_count($html, 'min-w-0 hidden lg:block flex-1'));

        // Transport order: previous, play/pause, next.
        $this->assertLessThan(
            strpos($html, 'data-test="global-player-toggle"'),
            strpos($html, 'data-test="global-player-previous"'),
        );
        $this->assertLessThan(
            strpos($html, 'data-test="global-player-next"'),
            strpos($html, 'data-test="global-player-toggle"'),
        );

        // Three zones on mobile: shuffle/repeat (left flank),
        // the centered transport trio, like/queue (right flank).
        // The two flanks are `flex-1`, so the trio sits exactly
        // in the middle; the wrappers dissolve on desktop
        // (`lg:contents`) and the flat desktop row returns.
        $this->assertSame(1, substr_count($html, 'order-1 flex flex-1 items-center gap-2 lg:order-none lg:contents'));
        $this->assertSame(1, substr_count($html, 'order-2 flex shrink-0 items-center gap-2 lg:order-none lg:contents'));
        $this->assertSame(1, substr_count($html, 'order-3 flex flex-1 items-center justify-end gap-2 lg:order-none lg:contents'));

        // Every bar button wears the play button's filled
        // palette: white fill / dark glyph in light mode,
        // zinc-900 fill / white glyph in dark mode. The trio
        // (toggle, prev, next) shares the exact class prefix;
        // like, queue and the follow ternary carry the same
        // dark-mode triple; the bar-context shuffle and repeat
        // get the fill from the shared component (the queue
        // panel's ghost styling is untouched).
        $this->assertSame(3, substr_count($html, 'rounded-full bg-white text-zinc-900'));
        $this->assertSame(3, substr_count($html, 'bg-white text-zinc-900 transition'));
        $this->assertSame(6, substr_count($html, 'dark:bg-zinc-900 dark:text-white dark:hover:bg-zinc-700'));
        $this->assertSame(2, substr_count($html, 'bg-white hover:bg-zinc-200 dark:bg-zinc-900 dark:hover:bg-zinc-700'));

        // The queue count pill inverts the button's own palette
        // (it sits INSIDE the filled button).
        $this->assertSame(1, substr_count($html, 'rounded-full bg-zinc-900 px-1.5'));

        // The bar's surface is inverted: dark in light mode,
        // light in dark mode, with the controls' variants
        // swapped to match.
        $this->assertSame(1, substr_count($html, 'border-t border-zinc-700 bg-zinc-900'));

        // The play/pause toggle: h-7 (24.5 px) -> 2.275 rem (31.85 px).
        $this->assertSame(1, substr_count($html, 'h-[2.275rem] w-[2.275rem] lg:h-7 lg:w-7'));

        // The 1.3x icon size: play + pause templates, the three
        // shuffle/repeat icons, the two like hearts and the queue
        // glyph -- eight in the bar.
        $this->assertSame(8, substr_count($html, 'h-[1.1375rem] w-[1.1375rem] lg:h-3.5 lg:w-3.5'));

        // The square h-6 buttons: previous, next, shuffle, repeat.
        $this->assertSame(4, substr_count($html, 'h-[1.95rem] w-[1.95rem] lg:h-6 lg:w-6'));

        // The h-3 icons: previous, next, the two follow variants and
        // the progress handle.
        $this->assertSame(5, substr_count($html, 'h-[0.975rem] w-[0.975rem] lg:h-3 lg:w-3'));

        // Text follows the same factor, with an explicit leading
        // (an arbitrary font size carries no line-height pair).
        $this->assertSame(1, substr_count($html, 'text-[1.1375rem] leading-5 lg:text-sm'));
        $this->assertSame(5, substr_count($html, 'text-[0.975rem] leading-4 lg:text-xs'));
        $this->assertSame(1, substr_count($html, 'text-[14.3px] leading-4 lg:text-[11px]'));
        $this->assertSame(1, substr_count($html, 'text-[13px] lg:text-[10px]'));

        // The seek bar: h-1 (3.5 px) -> 0.325 rem (4.55 px).
        $this->assertSame(1, substr_count($html, 'h-[0.325rem] lg:h-1'));

        // The queue panel keeps its own, bigger pair.
        $this->assertSame(2, substr_count($html, 'h-7 w-7 items-center justify-center rounded-full'));
        $this->assertStringContainsString('data-test="queue-panel-shuffle"', $html);
        $this->assertStringContainsString('data-test="queue-panel-repeat"', $html);
    }
}
