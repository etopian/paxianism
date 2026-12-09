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
 * The icon-only buttons on the track cards carry a tooltip.
 *
 * An icon says WHAT the control is ("a heart", "an arrow"), the
 * tooltip says what it DOES ("Like", "Repost", "Share"). Without
 * it the user has to guess from the glyph.
 *
 * The buttons that show a TEXT label (the menu items of the "more"
 * popup, the "Edit" link) need no tooltip -- the text is the
 * tooltip.
 */
class TrackCardTooltipsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The icon-only buttons of the SoundCloud track card and the
     * tooltip each one carries.
     *
     * The play button's tooltip FOLLOWS the state (it says "Pause"
     * while the track plays), so it is an Alpine binding.
     *
     * @var array<string, string>
     */
    private const TOOLTIPS = [
        'track-card-soundcloud-add-to-queue' => 'Add to queue',
        'track-card-soundcloud-like' => 'Like',
        'track-card-soundcloud-repost' => 'Repost',
        'track-card-soundcloud-share' => 'Share',
        'track-card-soundcloud-more' => 'More actions',
        'track-card-soundcloud-lyrics' => 'Lyrics',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_the_track_card_buttons_carry_a_tooltip(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'Tooltip test',
            'lyrics' => 'la la la',
        ]);

        $html = Livewire::actingAs($user)
            ->test(Index::class)
            ->html();

        foreach (self::TOOLTIPS as $marker => $tooltip) {
            $button = $this->buttonWithMarker($html, $marker);

            $this->assertNotNull(
                $button,
                'The track card must render the "'.$marker.'" button.',
            );

            $this->assertStringContainsString(
                'title="'.$tooltip.'"',
                (string) $button,
                'The "'.$marker.'" button must carry the "'.$tooltip.'" tooltip.',
            );
        }
    }

    public function test_the_play_button_tooltip_follows_the_state(): void
    {
        $user = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($user))->create();

        $html = Livewire::actingAs($user)
            ->test(Index::class)
            ->html();

        $button = (string) $this->buttonWithMarker($html, 'track-card-soundcloud-play');

        $this->assertStringContainsString(
            ':title="isLoading ? \'Loading\' : (showPauseIcon ? \'Pause\' : \'Play\')"',
            $button,
            'The play button must say "Loading" while the track buffers, "Pause" while it plays.',
        );
    }

    /**
     * The opening tag of the button carrying the given marker.
     */
    private function buttonWithMarker(string $html, string $marker): ?string
    {
        if (preg_match('/<button\b[^>]*'.preg_quote('data-test="'.$marker.'"', '/').'[^>]*>/s', $html, $matches) !== 1) {
            return null;
        }

        return $matches[0];
    }
}
