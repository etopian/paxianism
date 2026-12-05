<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Http\Middleware\SecurityHeaders;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The hardening response headers (checklist §6 / §10, audit
 * findings M-3, M-4 and M-5).
 */
class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_response_carries_the_content_security_policy(): void
    {
        $response = $this->get('/');

        $response->assertOk();

        $policy = (string) $response->headers->get('Content-Security-Policy');

        $this->assertNotSame('', $policy);
        $this->assertStringContainsString("default-src 'self'", $policy);
        $this->assertStringContainsString("object-src 'none'", $policy);
        $this->assertStringContainsString("base-uri 'self'", $policy);
        // The app must not be framable by a third-party site.
        $this->assertStringContainsString("frame-ancestors 'self'", $policy);
    }

    public function test_the_policy_can_be_switched_off(): void
    {
        config(['app.csp.enabled' => false]);

        $response = $this->get('/');

        $this->assertNull($response->headers->get('Content-Security-Policy'));
    }

    public function test_a_normal_page_cannot_be_framed_by_another_site(): void
    {
        // Laravel 13 no longer registers `FrameGuard` by default, so
        // nothing sent `X-Frame-Options` before this middleware
        // existed -- every route of the app was framable by any
        // site (a clickjacking hole). The header is set here.
        $response = $this->get('/');

        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');

        $policy = (string) $response->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("frame-ancestors 'self'", $policy);
    }

    public function test_a_track_page_cannot_be_framed_by_another_site(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->create([
            'persona_id' => PersonaTest::personaOf($user)->id,
            'is_public' => true,
        ]);

        $response = $this->get('/p/'.PersonaTest::personaOf($user)->slug.'/track/'.$track->slug);

        $response->assertOk();
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    }

    public function test_the_nosniff_and_referrer_headers_are_set(): void
    {
        $response = $this->get('/');

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_the_embed_route_gets_a_permissive_frame_ancestors_directive(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->create([
            'persona_id' => PersonaTest::personaOf($user)->id,
            'is_public' => true,
        ]);

        $response = $this->get('/embed/'.$user->username.'/'.$track->slug);

        $response->assertOk();

        $policy = (string) $response->headers->get('Content-Security-Policy');

        $this->assertStringContainsString('frame-ancestors *', $policy);
        // The rest of the policy still applies to the embed page.
        $this->assertStringContainsString("default-src 'self'", $policy);
        $this->assertNull($response->headers->get('X-Frame-Options'));
    }

    public function test_the_policy_builder_replaces_a_single_directive(): void
    {
        $policy = (new SecurityHeaders)->policy(['frame-ancestors' => 'https://example.com']);

        $this->assertStringContainsString('frame-ancestors https://example.com', $policy);
        $this->assertStringNotContainsString("frame-ancestors 'self'", $policy);
    }
}
