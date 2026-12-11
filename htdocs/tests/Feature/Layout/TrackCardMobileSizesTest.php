<?php

declare(strict_types=1);

namespace Tests\Feature\Layout;

use App\Livewire\Stream\Index;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The play button on the SoundCloud track card is 30% bigger on
 * mobile.
 *
 * Below `lg` the button is a touch target on a phone (or tablet)
 * screen: the round rose disc grows from `h-10 w-10` to
 * `h-[3.25rem] w-[3.25rem]` and the glyph inside from `h-4 w-4`
 * to `h-[1.3rem] w-[1.3rem]` -- the same +30% the header's
 * icon-only mobile row uses (the app's root font is 14px, so
 * `h-10` renders at 35px and ×1.3 is exactly 3.25rem).
 *
 * From `lg` up the labelled desktop row keeps the quiet size.
 *
 * The card is rendered through the stream page: the card view
 * calls `$this` (Blade component context), so it cannot be
 * rendered with a bare `Blade::render()`.
 */
class TrackCardMobileSizesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_the_play_button_is_thirty_percent_bigger_on_mobile(): void
    {
        $user = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'Mobile sizes',
            'is_public' => true,
        ]);

        // A signed-in user's stream renders the latest public
        // tracks with the SoundCloud card.
        $html = (string) Livewire::actingAs($user)
            ->test(Index::class)
            ->assertSee('Mobile sizes')
            ->html();

        // The disc AND the glyph scale together, desktop restores
        // the original sizes from `lg` up.
        $this->assertStringContainsString('h-[3.25rem] w-[3.25rem] lg:h-10 lg:w-10', $html);
        $this->assertStringContainsString('h-[1.3rem] w-[1.3rem] lg:h-4 lg:w-4', $html);
    }

    public function test_the_cover_sits_left_of_the_play_button_on_mobile(): void
    {
        $user = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'Cover placement',
            'is_public' => true,
        ]);

        $html = (string) Livewire::actingAs($user)
            ->test(Index::class)
            ->assertSee('Cover placement')
            ->html();

        // Below `sm` the cover is a SECOND copy inside the header
        // row, left of the play button (one markup node cannot sit
        // in two places). From `sm` up only the card-level artwork
        // column shows.
        $this->assertStringContainsString('data-test="track-card-soundcloud-artwork-mobile"', $html);
        $this->assertMatchesRegularExpression(
            '/sound__artwork[^\"]*hidden shrink-0[^\"]*sm:block/',
            $html,
            'The desktop artwork column must be hidden below sm.',
        );

        // The mobile copy comes BEFORE the play button in the
        // header row (the DOM order is the visual order -- the
        // row is a plain flex, no order utilities).
        $this->assertLessThan(
            strpos($html, 'data-test="track-card-soundcloud-play"'),
            strpos($html, 'data-test="track-card-soundcloud-artwork-mobile"'),
            'The mobile cover must precede the play button.',
        );
    }

    public function test_the_footer_icons_are_thirty_percent_bigger_on_mobile(): void
    {
        $user = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'Footer icon sizes',
            'is_public' => true,
            'lyrics' => 'La la la',
        ]);

        $html = (string) Livewire::actingAs($user)
            ->test(Index::class)
            ->assertSee('Footer icon sizes')
            ->html();

        // The seven footer ACTION icons (like, repost, lyrics, edit,
        // promote, share, more) grow from `h-3.5 w-3.5` (12.25 px at
        // the 14 px root) to exactly 1.3x below `lg` -- the same
        // mobile scaling the header icons and the play button use.
        // This fixture renders six of them: the like button draws
        // ONE of its two variants (filled XOR outline) and promote
        // is admin-only, absent for this viewer. The add-to-queue
        // icon in the header row is 30% bigger at EVERY breakpoint
        // (it has no `lg:` variant any more -- see the test below).
        $this->assertSame(6, substr_count($html, 'h-[1.1375rem] w-[1.1375rem] lg:h-3.5 lg:w-3.5'));

        // The things that are NOT footer action buttons keep their
        // size: the More-menu item icons (Download, Add to
        // playlist, Add as related track, Post to community) and
        // the comment composer's send icon.
        $this->assertSame(6, substr_count($html, '"h-3.5 w-3.5'));
    }

    public function test_the_add_to_queue_button_is_thirty_percent_bigger_on_mobile(): void
    {
        $user = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'Queue button size',
            'is_public' => true,
        ]);

        $html = (string) Livewire::actingAs($user)
            ->test(Index::class)
            ->assertSee('Queue button size')
            ->html();

        // The button lives in the card's header row, where it is a
        // TOUCH TARGET on a phone: it is 30% bigger -- the padding
        // (0.5rem -> 0.65rem, 0.25rem -> 0.325rem) and the glyph
        // (h-3.5 -> h-[1.1375rem]) scale together, the same 1.3x
        // the play button uses. The DESKTOP is the same size (the
        // user asked for the desktop to grow by 30% as well), so
        // there is no `lg:` variant to restore.
        $this->assertStringContainsString('px-[0.65rem] py-[0.325rem]', $html);
        $this->assertStringNotContainsString('lg:px-2 lg:py-1', $html);

        // The glyph of the queue button (the other footer icons
        // share the class, so the button's own markup is checked).
        $button = $this->extractQueueButton($html);

        $this->assertStringContainsString('h-[1.1375rem] w-[1.1375rem]', $button);
        $this->assertStringNotContainsString('lg:h-3.5 lg:w-3.5', $button);
        $this->assertStringNotContainsString('"h-3.5 w-3.5"', $button);
    }

    /**
     * The markup of the card's add-to-queue button.
     */
    private function extractQueueButton(string $html): string
    {
        $start = strpos($html, 'data-test="track-card-soundcloud-add-to-queue"');
        $this->assertNotFalse($start, 'The card must render the add-to-queue button.');

        // The button's markup runs from the opening <button> to its
        // closing </button> -- the marker sits on the opening tag, so
        // the block starts a little earlier and ends after the
        // glyph.
        $from = max(0, (int) strrpos(substr($html, 0, $start), '<button'));
        $to = strpos($html, '</button>', $start);

        $this->assertNotFalse($to);

        return substr($html, $from, $to - $from);
    }
}
