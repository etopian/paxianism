<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Models\Track;
use App\Models\User;
use App\Support\Csp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The Content Security Policy nonce.
 *
 * The app runs the CSP-safe build of Alpine (see
 * `config/livewire.php`), so the inline scripts are down to the
 * three the framework needs: the anti-flicker script, Flux's
 * appearance script and Livewire's bootstrap script. All three
 * carry the request's nonce, and the policy names that nonce
 * instead of `'unsafe-inline'` -- so an injected `<script>` (the
 * payload of an XSS) has no nonce and is blocked.
 */
class CspNonceTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_policy_names_the_nonce_instead_of_allowing_inline_scripts(): void
    {
        $policy = (string) $this->get('/')->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("script-src 'self' https://challenges.cloudflare.com 'nonce-", $policy);

        // `'unsafe-inline'` would allow ANY inline script, which is
        // exactly what the nonce replaces.
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $policy);
    }

    public function test_every_inline_script_of_the_page_carries_the_nonce(): void
    {
        $response = $this->get('/');

        $response->assertOk();

        $policy = (string) $response->headers->get('Content-Security-Policy');

        $this->assertSame(
            1,
            preg_match("#script-src 'self' https://challenges\.cloudflare\.com 'nonce-([^']+)'#", $policy, $matches),
            'The policy must name exactly one nonce.',
        );

        $nonce = $matches[1];

        $html = (string) $response->getContent();

        // Every inline script of the page (the anti-flicker script
        // and Flux's appearance script) carries the nonce. The
        // JSON-LD block is a data block, not an executable script,
        // so it does not need one.
        preg_match_all('/<script(?![^>]*\bsrc=)([^>]*)>/i', $html, $scripts);

        $this->assertNotEmpty($scripts[0], 'The page must render at least one inline script.');

        foreach ($scripts[0] as $script) {
            if (str_contains($script, 'application/ld+json')) {
                continue;
            }

            $this->assertStringContainsString('nonce="'.$nonce.'"', $script);
        }
    }

    public function test_the_nonce_is_random_and_stable_within_the_request(): void
    {
        $csp = app(Csp::class);

        // The same value for the whole request: the policy and the
        // markup have to agree.
        $this->assertSame($csp->nonce(), $csp->nonce());

        // A fresh instance draws a fresh value, so the nonce cannot
        // be predicted from an earlier one.
        $this->assertNotSame($csp->nonce(), (new Csp)->nonce());

        // 16 random bytes, base64 encoded.
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9+\/=]{24}$/', $csp->nonce());
    }

    public function test_the_embed_page_carries_the_nonce_on_its_inline_script(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);

        $response = $this->get(route('tracks.embed', ['persona' => PersonaTest::personaOf($owner), 'track' => $track->slug]));

        $response->assertOk();

        $policy = (string) $response->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("script-src 'self' https://challenges.cloudflare.com 'nonce-", $policy);
        $this->assertStringContainsString('frame-ancestors *', $policy);

        preg_match("/'nonce-([^']+)'/", $policy, $matches);

        $this->assertStringContainsString(
            'nonce="'.$matches[1].'"',
            (string) $response->getContent(),
        );
    }
}
