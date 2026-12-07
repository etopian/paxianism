<?php

namespace Tests\Feature\Legal;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The legal pages -- the Terms of Service and the Privacy Policy.
 *
 * They are PUBLIC (a visitor reads them BEFORE ticking the
 * registration checkbox) and they are linked from the registration
 * form and from the sitemap.
 */
class LegalPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_terms_of_service_are_public(): void
    {
        $response = $this->get(route('terms.show'));

        $response->assertOk()
            ->assertSee('Terms of Service')
            ->assertSee('data-test="legal-terms-page"', false);
    }

    public function test_the_privacy_policy_is_public(): void
    {
        $response = $this->get(route('policy.show'));

        $response->assertOk()
            ->assertSee('Privacy Policy')
            ->assertSee('data-test="legal-policy-page"', false);
    }

    public function test_the_terms_link_to_the_privacy_policy(): void
    {
        $this->get(route('terms.show'))
            ->assertOk()
            ->assertSee(route('policy.show'), false);
    }

    public function test_the_privacy_policy_links_to_the_terms(): void
    {
        $this->get(route('policy.show'))
            ->assertOk()
            ->assertSee(route('terms.show'), false);
    }

    public function test_both_pages_are_in_the_sitemap(): void
    {
        $xml = $this->get('/sitemap-static-1.xml')->assertOk()->getContent();

        $this->assertStringContainsString(route('terms.show'), $xml);
        $this->assertStringContainsString(route('policy.show'), $xml);
    }
}
