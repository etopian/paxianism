<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Tracks\ShareModal;
use App\Models\Track;
use App\Models\User;
use App\Support\AudioUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * Coverage for the embeddable player:
 *
 *   - the `/embed/{track}` route and its standalone page
 *   - the framing headers (no X-Frame-Options, a permissive
 *     Content-Security-Policy: frame-ancestors)
 *   - the visibility rules (public tracks only, the owner keeps
 *     a preview)
 *   - the "Embed" tab of the share modal
 */
class EmbedTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_embed_page_renders_the_player(): void
    {
        $owner = User::factory()->create(['username' => 'demo']);
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'title' => 'Midnight Drive',
            'slug' => 'midnight-drive',
            'is_public' => true,
        ]);

        $response = $this->get(route('tracks.embed', ['persona' => PersonaTest::personaOf($owner), 'track' => $track->slug]));

        $response->assertOk();

        $html = $response->getContent();

        $this->assertStringContainsString('Midnight Drive', (string) $html);
        // The audio src is a SIGNED url addressed by the opaque stream
        // key (the embed gets its own, longer-lived signature, so the
        // exact url is not the one `AudioUrl::stream()` mints).
        $this->assertStringContainsString('/audio/'.$track->stream_key, (string) $html);
        $this->assertStringContainsString('signature=', (string) $html);
        $this->assertStringContainsString('<audio', (string) $html);
    }

    public function test_the_embed_page_is_standalone(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);

        $html = (string) $this->get(route('tracks.embed', ['persona' => PersonaTest::personaOf($owner), 'track' => $track->slug]))->getContent();

        // No layout, no Livewire, no Vite assets: the page is loaded
        // inside somebody else's iframe and must not depend on the
        // host page.
        $this->assertStringNotContainsString('<livewire:', $html);
        $this->assertStringNotContainsString('/build/assets/', $html);
        $this->assertStringNotContainsString('</body>', substr($html, 0, 200));
    }

    public function test_the_embed_response_allows_cross_site_framing(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);

        $response = $this->get(route('tracks.embed', ['persona' => PersonaTest::personaOf($owner), 'track' => $track->slug]));

        $response->assertOk();
        $response->assertHeaderMissing('X-Frame-Options');

        // The embed route keeps the app-wide policy but replaces its
        // `frame-ancestors` directive with a permissive value.
        $policy = (string) $response->headers->get('Content-Security-Policy');

        $this->assertStringContainsString('frame-ancestors *', $policy);
        $this->assertStringContainsString("default-src 'self'", $policy);
    }

    public function test_the_frame_ancestors_can_be_restricted(): void
    {
        config(['app.embed_frame_ancestors' => 'https://blog.example.com']);

        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);

        $policy = (string) $this->get(route('tracks.embed', ['persona' => PersonaTest::personaOf($owner), 'track' => $track->slug]))
            ->headers->get('Content-Security-Policy');

        $this->assertStringContainsString('frame-ancestors https://blog.example.com', $policy);
    }

    public function test_a_private_track_cannot_be_embedded_by_a_stranger(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => false]);

        $this->get(route('tracks.embed', ['persona' => PersonaTest::personaOf($owner), 'track' => $track->slug]))->assertNotFound();

        $this->actingAs($stranger)
            ->get(route('tracks.embed', ['persona' => PersonaTest::personaOf($owner), 'track' => $track->slug]))
            ->assertNotFound();
    }

    public function test_the_owner_can_preview_their_own_private_embed(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => false]);

        $this->actingAs($owner)
            ->get(route('tracks.embed', ['persona' => PersonaTest::personaOf($owner), 'track' => $track->slug]))
            ->assertOk();
    }

    public function test_the_share_modal_has_an_embed_tab_with_the_snippet(): void
    {
        $owner = User::factory()->create(['username' => 'demo']);
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'title' => 'Midnight Drive',
            'slug' => 'midnight-drive',
            'is_public' => true,
        ]);

        $component = Livewire::test(ShareModal::class)
            ->call('openShare', $track->id);

        $html = $component->html();

        $this->assertStringContainsString('data-test="share-modal-tab-embed"', $html);
        $this->assertStringContainsString('data-test="share-modal-panel-embed"', $html);
        $this->assertStringContainsString('data-test="share-modal-embed-code"', $html);
        $this->assertStringContainsString('data-test="share-modal-embed-instructions"', $html);

        $expected = route('tracks.embed', ['persona' => PersonaTest::personaOf($owner), 'track' => 'midnight-drive']);

        $this->assertStringContainsString($expected, $html);
        $this->assertStringContainsString('<iframe', $html);
    }

    public function test_the_embed_snippet_is_valid_html(): void
    {
        $owner = User::factory()->create(['username' => 'demo']);
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'title' => 'Midnight Drive',
            'slug' => 'midnight-drive',
            'is_public' => true,
        ]);

        $component = Livewire::test(ShareModal::class)->call('openShare', $track->id);

        $code = $component->instance()->embedCode();

        $this->assertStringStartsWith('<iframe ', $code);
        $this->assertStringContainsString('src="'.route('tracks.embed', ['persona' => PersonaTest::personaOf($owner), 'track' => 'midnight-drive']).'"', $code);
        $this->assertStringContainsString('allow="autoplay"', $code);
        $this->assertStringContainsString('</iframe>', $code);
        $this->assertStringContainsString('Midnight Drive by ', $code);
    }

    public function test_the_username_prefix_must_match_the_tracks_owner(): void
    {
        $owner = User::factory()->create(['username' => 'demo']);
        $other = User::factory()->create(['username' => 'someone-else']);
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'title' => 'Midnight Drive',
            'slug' => 'midnight-drive',
            'is_public' => true,
        ]);

        // The right track under the wrong owner is a 404.
        $this->get(route('tracks.embed', ['persona' => PersonaTest::personaOf($other), 'track' => $track->slug]))
            ->assertNotFound();

        // And the right owner with the right slug renders.
        $this->get(route('tracks.embed', ['persona' => PersonaTest::personaOf($owner), 'track' => $track->slug]))
            ->assertOk();
    }

    public function test_the_webserver_instructions_are_documented_in_the_project_docs(): void
    {
        // docs/EMBEDDING.md documents the nginx / Apache / Caddy
        // configuration, so it lives in the REPOSITORY's docs/ folder --
        // next to the docker stack it talks about -- and not inside the
        // Laravel application (htdocs/), which is what the containers
        // mount.
        $path = base_path('../docs/EMBEDDING.md');

        $this->assertFileExists($path);

        $contents = (string) file_get_contents($path);

        foreach (['nginx', 'Apache', 'Caddy', 'X-Frame-Options', 'frame-ancestors', 'EMBED_FRAME_ANCESTORS'] as $needle) {
            $this->assertStringContainsString($needle, $contents);
        }
    }
}
