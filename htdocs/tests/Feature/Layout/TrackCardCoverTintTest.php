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
 * The SoundCloud track card is tinted with the track's COVER
 * COLORS -- the same mode-aware gradient the track page's hero
 * carries (`coverTint`, resources/js/cover-tint.js).
 *
 * The server extracts a LIGHT and a DARK derivative of each of
 * the two dominant pixel clusters at upload time
 * (`Track::extractAndSaveCoverColors()`): the LIGHT pair reads
 * on the dark page, the DARK pair on the light one. The Alpine
 * factory picks the right pair live when the appearance
 * toggles. A track without cover colors sends an EMPTY payload
 * (`[]`) and the factory falls back to the DEFAULT brand
 * gradient (violet into rose) -- the same pairing the page hero
 * uses.
 */
class TrackCardCoverTintTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_card_carries_the_cover_tint_like_the_track_page(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'Tinted card',
            'cover_colors' => [
                'color_one_light' => '#ff8a80',
                'color_two_light' => '#ff1744',
                'color_one_dark' => '#b71c1c',
                'color_two_dark' => '#7f0000',
            ],
        ]);

        $html = Livewire::actingAs($user)->test(Index::class)->html();

        // The scope carries the SAME payload the track page's
        // hero carries. `@js()` hex-escapes the quotes, so the
        // attribute is valid HTML and the CSP-safe Alpine build
        // can parse it (the factory decodes the JSON string).
        $this->assertStringContainsString('x-data="coverTint({ colorsJson:', $html);
        // CARD ONLY: the card opts into the PRIMARY-ONLY gradient
        // (the cover's first color fading into a slight variation
        // of itself, 50% -> 25% alpha) -- the page hero and the
        // sidebar keep the primary -> secondary pair.
        $this->assertStringContainsString('primaryOnly: true })', $html);
        $this->assertStringContainsString('\u0022color_one_light\u0022:\u0022#ff8a80\u0022', $html);
        $this->assertStringContainsString('\u0022color_one_dark\u0022:\u0022#b71c1c\u0022', $html);

        // The card's WAVEFORM factory gets the same payload, so
        // the bars are tinted like the track page's hero
        // (`_applyExtractedColors()` paints them mode-aware).
        // The card root's `coverTint` scope carries it as
        // `colorsJson`; only the inner `cardWaveform` scope
        // names it `coverColorsJson`.
        $this->assertStringContainsString('coverColorsJson: ', $html);

        // The style binding and the debugging flag, exactly like
        // the track page's hero (`data-test="track-page-hero"`).
        $this->assertStringContainsString(':style="coverTintStyle"', $html);
        $this->assertStringContainsString(':data-has-cover-tint="hasCoverTint ? \'true\' : \'false\'"', $html);
    }

    public function test_a_card_without_cover_colors_sends_an_empty_payload(): void
    {
        // A cover-less track has NO colors -- the view sends an
        // EMPTY JSON ARRAY (never null) and the factory renders
        // the DEFAULT brand gradient for it.
        $user = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'Plain card',
            'cover_colors' => null,
        ]);

        $html = Livewire::actingAs($user)->test(Index::class)->html();

        // `json_encode([])` is `[]`, and `@js()` wraps it as a
        // STRING -- the factory's `parseJson` decodes it and
        // `hasCoverTint` stays false (brand gradient). NEVER
        // null: JSON has no undefined.
        $this->assertStringContainsString("x-data=\"coverTint({ colorsJson: '[]', primaryOnly: true })\"", $html);
    }
}
