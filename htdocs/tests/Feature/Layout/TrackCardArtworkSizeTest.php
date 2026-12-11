<?php

declare(strict_types=1);

namespace Tests\Feature\Layout;

use App\Livewire\Stream\Index;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The cover on the SoundCloud track card is as LARGE AS THE CARD
 * on the desktop.
 *
 * The card's height is set by its content column (the header, the
 * waveform and the footer), so the artwork column is a
 * fixed-width column on `sm`+ and the cover FILLS it as a SQUARE
 * (`sm:h-auto sm:w-full sm:aspect-square`): the artwork is as
 * large as the card's height, it is square on every card, and the
 * waveform and the actions stay to its right.
 *
 * The width has to be DEFINITE. A cover whose width is derived
 * from its height (`aspect-ratio` + `h-full`) is measured before
 * the card knows how tall it is: the column collapses to a couple
 * of pixels and the artwork overlaps the title and the waveform.
 * A fixed width keeps the layout honest.
 *
 * Below `sm` nothing changes: the artwork column is hidden and
 * the SECOND copy of the cover -- the one inside the header row,
 * left of the play button -- keeps its old 80 px size.
 */
class TrackCardArtworkSizeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_desktop_artwork_column_has_a_definite_width(): void
    {
        $html = $this->renderCard();

        $this->assertMatchesRegularExpression(
            '/sound__artwork[^"]*hidden shrink-0[^"]*sm:block[^"]*sm:w-44/',
            $html,
            'The desktop artwork column must have a definite width (the app root is 14px, so `w-44` is 154px).',
        );
    }

    public function test_the_desktop_cover_is_a_square_that_fills_the_artwork_column(): void
    {
        $html = $this->renderCard();

        // `sm:h-auto` is load-bearing: the base `h-20` would be a
        // DEFINITE height, and an aspect ratio only computes the
        // height when it is not. Without it the cover stays 70px
        // tall in a 154px column.
        $this->assertStringContainsString(
            'sm:h-auto sm:w-full sm:aspect-square',
            $html,
            'The desktop cover must be a SQUARE that fills the artwork column.',
        );
    }

    public function test_the_mobile_cover_keeps_its_size(): void
    {
        $html = $this->renderCard();

        // The MOBILE copy (the one inside the header row) is
        // rendered WITHOUT the `large` flag, so it keeps the plain
        // 80 px (`h-20 w-20`) size on every screen -- it does NOT
        // fill anything.
        $mobile = $this->segment($html, 'data-test="track-card-soundcloud-artwork-mobile"', 'data-test="track-card-soundcloud-play"');

        $this->assertStringContainsString('h-20 w-20', $mobile);
        $this->assertStringNotContainsString('sm:h-full', $mobile);
        $this->assertStringNotContainsString('sm:w-44', $mobile);
    }

    /**
     * The markup between two markers.
     */
    private function segment(string $html, string $from, string $to): string
    {
        $start = strpos($html, $from);
        $end = strpos($html, $to);

        $this->assertNotFalse($start, "{$from} is missing from the card.");
        $this->assertNotFalse($end, "{$to} is missing from the card.");

        return substr($html, (int) $start, (int) $end - (int) $start);
    }

    /**
     * The stream page renders the SoundCloud card.
     */
    private function renderCard(): string
    {
        $user = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'Artwork size',
            'is_public' => true,
        ]);

        return (string) Livewire::actingAs($user)
            ->test(Index::class)
            ->assertSee('Artwork size')
            ->html();
    }
}
