<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Stream\Index as StreamIndex;
use App\Livewire\Tracks\ShareModal;
use App\Livewire\Tracks\Show as TracksShow;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * Coverage for the share modal:
 *
 *   - the "Share" button on the track card (public tracks only)
 *   - the "Share" button on the track page, next to "Lyrics"
 *   - the layout-level modal: the share link, the copy button
 *     and the per-network share targets
 */
class ShareModalTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_share_modal_opens_with_the_track_url(): void
    {
        $owner = User::factory()->create(['username' => 'demo']);
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'title' => 'Midnight Drive',
            'slug' => 'midnight-drive',
            'is_public' => true,
        ]);

        $expected = route('tracks.show', ['persona' => PersonaTest::personaOf($owner), 'track' => 'midnight-drive']);

        $component = Livewire::test(ShareModal::class)
            ->call('openShare', $track->id)
            ->assertSet('open', true)
            ->assertSet('trackTitle', 'Midnight Drive')
            ->assertSet('shareUrl', $expected);

        $this->assertStringContainsString('data-test="share-modal-url"', $component->html());
        $this->assertStringContainsString($expected, $component->html());
    }

    public function test_the_share_modal_closes_again(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);

        Livewire::test(ShareModal::class)
            ->call('openShare', $track->id)
            ->assertSet('open', true)
            ->call('close')
            ->assertSet('open', false)
            ->assertSet('trackId', null)
            ->assertSet('shareUrl', null);
    }

    public function test_a_private_track_cannot_be_shared(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => false]);

        Livewire::test(ShareModal::class)
            ->call('openShare', $track->id)
            ->assertSet('open', false)
            ->assertSet('shareUrl', null);
    }

    public function test_the_share_modal_ignores_a_missing_track(): void
    {
        Livewire::test(ShareModal::class)
            ->call('openShare', 999999)
            ->assertSet('open', false);
    }

    public function test_the_share_targets_point_at_the_track_url(): void
    {
        $owner = User::factory()->create(['username' => 'demo']);
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'title' => 'Midnight Drive',
            'slug' => 'midnight-drive',
            'is_public' => true,
        ]);

        $component = Livewire::test(ShareModal::class)->call('openShare', $track->id);

        $targets = $component->instance()->shareTargets();

        $this->assertNotEmpty($targets);

        foreach ($targets as $target) {
            $this->assertArrayHasKey('label', $target);
            $this->assertArrayHasKey('url', $target);
            $this->assertStringContainsString(
                rawurlencode(route('tracks.show', ['persona' => PersonaTest::personaOf($owner), 'track' => 'midnight-drive'])),
                $target['url'],
            );
        }

        $keys = array_column($targets, 'key');

        $this->assertContains('x', $keys);
        $this->assertContains('email', $keys);

        // The email target is a mailto: link, the others are http(s).
        foreach ($targets as $target) {
            if ($target['key'] === 'email') {
                $this->assertStringStartsWith('mailto:', $target['url']);
            } else {
                $this->assertStringStartsWith('https://', $target['url']);
            }
        }
    }

    public function test_the_share_button_is_rendered_on_a_public_track_card(): void
    {
        $owner = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);

        $html = Livewire::actingAs($owner)
            ->test(StreamIndex::class)
            ->html();

        $this->assertStringContainsString('data-test="track-card-soundcloud-share"', $html);

        // The card dispatches the window event the modal listens for.
        $this->assertStringContainsString('show-track-share', $html);
    }

    public function test_the_share_button_is_not_rendered_for_a_private_track(): void
    {
        $owner = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => false]);

        $html = Livewire::actingAs($owner)
            ->test(StreamIndex::class)
            ->html();

        $this->assertStringNotContainsString('data-test="track-card-soundcloud-share"', $html);
    }

    public function test_the_track_page_has_a_share_button_next_to_the_lyrics_button(): void
    {
        $owner = User::factory()->create();
        $visitor = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);

        $html = Livewire::actingAs($visitor)
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
            ->html();

        $this->assertStringContainsString('data-test="lyrics-button"', $html);
        $this->assertStringContainsString('data-test="share-button"', $html);

        // The button opens the layout-level modal.
        $this->assertStringContainsString('show-track-share', $html);
    }

    public function test_every_share_target_renders_a_brand_icon(): void
    {
        $owner = User::factory()->create(['username' => 'demo']);
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'title' => 'Midnight Drive',
            'slug' => 'midnight-drive',
            'is_public' => true,
        ]);

        $html = Livewire::test(ShareModal::class)
            ->call('openShare', $track->id)
            ->html();

        preg_match_all('/data-test="share-modal-target-([a-z]+)"(.*?)<\/a>/s', $html, $matches, PREG_SET_ORDER);

        $this->assertCount(6, $matches);

        foreach ($matches as [$match, $key, $markup]) {
            $this->assertStringContainsString('<svg', $markup, "The {$key} target should render an icon.");
            $this->assertStringContainsString('viewBox="0 0 24 24"', $markup);
        }
    }

    public function test_the_share_icon_component_is_themed_with_the_brand_colours(): void
    {
        $contents = (string) file_get_contents(resource_path('views/components/share-icon.blade.php'));

        foreach (['x', 'facebook', 'whatsapp', 'telegram', 'reddit'] as $key) {
            $this->assertStringContainsString("'{$key}' =>", $contents);
        }

        // The email target is not a brand, so it uses the envelope.
        $this->assertStringContainsString("'email'", $contents);
        $this->assertStringContainsString('M21.75 6.75v10.5', $contents);
    }

    public function test_the_modal_is_mounted_in_both_layouts(): void
    {
        foreach (['app/header', 'landing'] as $layout) {
            $contents = (string) file_get_contents(resource_path("views/layouts/{$layout}.blade.php"));

            $this->assertStringContainsString('livewire:tracks.share-modal', $contents);
        }
    }
}
