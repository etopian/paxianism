<?php

declare(strict_types=1);

namespace Tests\Feature\Layout;

use App\Livewire\Stream\Index as StreamIndex;
use App\Livewire\Tracks\Show as TracksShow;
use App\Models\Track;
use App\Models\User;
use App\Support\StorageUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The cover LIGHTBOX.
 *
 * The full cover opens in an overlay -- from the track card (the
 * little button in the corner of the artwork) and from the track
 * page's hero. It is the `alpine-tailwind-lightbox` plugin with the
 * app's OWN template (the plugin's markup cannot be read by the
 * CSP-safe build of Alpine).
 */
class CoverLightboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_track_card_carries_a_lightbox_trigger(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'A track with a cover',
            'is_public' => true,
            'cover_image_path' => 'covers/lightbox.jpg',
        ]);

        $html = (string) Livewire::actingAs($user)
            ->test(StreamIndex::class)
            ->assertSee('A track with a cover')
            ->html();

        $this->assertStringContainsString('data-test="track-card-cover-expand"', $html);
        $this->assertStringContainsString('x-lightbox:group="covers"', $html);
        $this->assertStringContainsString('x-lightbox="{ url: ', $html);
    }

    public function test_a_track_without_a_cover_carries_no_lightbox_trigger(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'A track without a cover',
            'is_public' => true,
            'cover_image_path' => null,
        ]);

        $html = (string) Livewire::actingAs($user)
            ->test(StreamIndex::class)
            ->assertSee('A track without a cover')
            ->html();

        $this->assertStringNotContainsString('data-test="track-card-cover-expand"', $html);
    }

    public function test_the_track_page_hero_carries_a_lightbox_trigger(): void
    {
        Storage::fake('public');

        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $track = Track::factory()->for($persona)->create([
            'is_public' => true,
            'cover_image_path' => 'covers/hero.jpg',
        ]);

        $html = (string) Livewire::actingAs($owner)
            ->test(TracksShow::class, ['persona' => $persona, 'track' => $track])
            ->assertOk()
            ->html();

        $this->assertStringContainsString('data-test="track-cover-lightbox"', $html);
        $this->assertStringContainsString('x-lightbox:group="covers"', $html);
    }

    /**
     * The lightbox opens the LARGE variant (1024x1024), not the
     * 512px thumbnail the cards use -- the overlay blows the
     * picture up to the size of the screen.
     */
    public function test_the_lightbox_opens_the_large_variant(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'A track with a large cover',
            'is_public' => true,
            'cover_image_path' => 'covers/original.jpg',
            'cover_thumb_path' => 'covers/thumbs/original.jpg',
            'cover_large_path' => 'covers/large/original.jpg',
        ]);

        $html = (string) Livewire::actingAs($user)
            ->test(StreamIndex::class)
            ->assertSee('A track with a large cover')
            ->html();

        // The URL travels inside the `x-lightbox` attribute (a JS
        // string literal, so the slashes are escaped).
        $this->assertSame(
            1,
            preg_match('/x-lightbox="\{ url: \'([^\']+)\'/', $html, $matches),
            'the card must carry a lightbox trigger',
        );

        $this->assertSame(
            StorageUrl::public('covers/large/original.jpg'),
            str_replace('\/', '/', $matches[1]),
            'the lightbox must open the large variant, not the card-size thumbnail',
        );
    }

    public function test_the_layout_mounts_the_lightbox_once(): void
    {
        $response = $this->get('/');
        $response->assertOk();

        // The element the plugin looks for: with it in the markup
        // the plugin does NOT inject its own (unreadable) template.
        $this->assertSame(1, substr_count($response->getContent(), 'id="lightbox-covers"'));
        $this->assertStringContainsString('data-test="lightbox"', $response->getContent());
    }

    public function test_the_lightbox_template_is_readable_by_the_csp_safe_build(): void
    {
        // The plugin's own template uses an arrow function, a
        // template literal and optional chaining -- none of which
        // the CSP-safe build of Alpine can read. Ours must not.
        // The COMMENTS are stripped first: they talk ABOUT the
        // template literals and the arrow functions.
        $template = (string) preg_replace('/\{\{--.*?--\}\}/s', '', (string) file_get_contents(resource_path('views/components/lightbox.blade.php')));

        $this->assertStringNotContainsString('?.', $template, 'The lightbox template must not use optional chaining.');
        $this->assertStringNotContainsString('`', $template, 'The lightbox template must not use a template literal.');
        $this->assertStringNotContainsString('=>', $template, 'The lightbox template must not use an arrow function.');
        $this->assertStringNotContainsString('x-effect', $template, 'The lightbox template must not use an x-effect.');
    }
}
