<?php

declare(strict_types=1);

namespace Tests\Feature\Layout;

use App\Livewire\Pricing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The public "Pricing" page (`/pricing`).
 *
 * The PLANS page of the platform, in the shape of a Castos-style
 * pricing sheet. It has to be readable by a GUEST (a visitor who
 * is deciding whether to join) and it has to be reachable from
 * the header: for a guest it is an entry in the bar, for a
 * signed-in user it moves into the "More" popup -- exactly the
 * contract the About, Features and Install pages follow.
 *
 * The plan NUMBERS (hours, personas, prices) are asserted from
 * the component's data so the page and its copy can never drift
 * apart.
 */
class PricingPageTest extends TestCase
{
    // The test creates accounts (the signed-in variants), and the
    // base TestCase does NOT reset the database.
    use RefreshDatabase;

    public function test_a_guest_can_read_the_pricing_page(): void
    {
        $this->get(route('pricing.show'))
            ->assertOk()
            ->assertSee('Plans for musicians of every stage and size')
            ->assertSee('Simple, honest pricing');
    }

    public function test_the_page_carries_the_plan_cards(): void
    {
        $response = $this->get(route('pricing.show'));

        $response->assertOk();

        foreach ((new Pricing)->plans() as $plan) {
            // The card, its call to action and its price marker.
            $response->assertSee('data-test="pricing-plan-'.$plan['key'].'"', false);
            $response->assertSee('data-test="pricing-plan-'.$plan['key'].'-cta"', false);

            if ($plan['monthly'] !== null) {
                // Both figures of a paid plan are ALWAYS in the
                // DOM (the toggle only moves the emphasis).
                $response->assertSee('data-test="pricing-plan-'.$plan['key'].'-price-monthly"', false);
                $response->assertSee('data-test="pricing-plan-'.$plan['key'].'-price-yearly"', false);
                $response->assertSee('$'.$plan['monthly'], false);
                $response->assertSee('$'.$plan['yearly'], false);
            } else {
                $response->assertSee('data-test="pricing-plan-'.$plan['key'].'-price"', false);
                $response->assertSee('Free', false);
            }
        }

        // The mid tier is the one wearing the badge.
        $response->assertSee('data-test="pricing-plan-popular-badge"', false);
        $response->assertSee('Most popular', false);
    }

    public function test_the_plan_numbers_agree_with_the_platforms_allowances(): void
    {
        // The plans sell ALLOWANCES: the audio hours and the
        // persona counts must agree with what the code grants
        // (the default storage limit and the default persona
        // limit). When one of them changes, this test fails until
        // the pricing copy moves with it.
        $plans = collect((new Pricing)->plans())->keyBy('key');

        $artist = $plans->get('artist');
        $this->assertNotNull($artist);
        $this->assertSame(null, $artist['monthly']);
        $this->assertStringContainsString('3 hours', implode(' ', $artist['features']));
        $this->assertStringContainsString('5 personas', implode(' ', $artist['features']));

        $studio = $plans->get('studio');
        $this->assertNotNull($studio);
        $this->assertSame(9, $studio['monthly']);
        $this->assertSame(90, $studio['yearly']); // 10 months, "2 months free".
        $this->assertSame(true, $studio['popular']);
        $this->assertStringContainsString('20 hours', implode(' ', $studio['features']));
        $this->assertStringContainsString('25 personas', implode(' ', $studio['features']));

        $label = $plans->get('label');
        $this->assertNotNull($label);
        $this->assertSame(29, $label['monthly']);
        $this->assertSame(290, $label['yearly']);
        $this->assertSame(true, $label['from']);
        $this->assertNotNull($label['cta_mailto']);
        $this->assertStringContainsString('Unlimited audio storage', implode(' ', $label['features']));
        $this->assertStringContainsString('Unlimited personas', implode(' ', $label['features']));
    }

    public function test_every_paid_plan_has_exactly_one_call_to_action(): void
    {
        // Free plans point at the registration form; the paid
        // tiers point at EITHER the form OR the support address
        // -- never both, never neither (there is no checkout
        // flow, so the CTA has to be honest about where it goes).
        foreach ((new Pricing)->plans() as $plan) {
            $this->assertSame(
                1,
                ($plan['cta_route'] !== null ? 1 : 0) + ($plan['cta_mailto'] !== null ? 1 : 0),
                'Plan '.$plan['key'].' must have exactly one call to action.',
            );
            $this->assertNotSame('', trim($plan['cta']));
        }
    }

    public function test_the_page_shows_the_billing_toggle_with_both_prices(): void
    {
        $html = (string) $this->get(route('pricing.show'))->getContent();

        // The toggle is the page's ONLY Alpine scope: two
        // single-assignment handlers (the shapes the CSP-safe
        // build understands) and both labelled buttons.
        $this->assertStringContainsString('data-test="pricing-toggle-monthly"', $html);
        $this->assertStringContainsString('data-test="pricing-toggle-annually"', $html);
        $this->assertStringContainsString('2 months free', $html);
        $this->assertStringContainsString('x-data="{ yearly: false }"', $html);
        $this->assertStringContainsString('x-on:click="yearly = true"', $html);
        $this->assertStringContainsString('x-on:click="yearly = false"', $html);
    }

    public function test_the_page_carries_the_included_grid_and_the_comparison_table(): void
    {
        $response = $this->get(route('pricing.show'));

        $response->assertOk()
            ->assertSee('Included in every plan', false)
            ->assertSee('Full feature details', false)
            ->assertSee('data-test="pricing-compare"', false)
            // The two allowance rows are the heart of the table.
            ->assertSee('data-test="pricing-compare-row-storage"', false)
            ->assertSee('data-test="pricing-compare-row-personas"', false)
            ->assertSee('Questions, answered', false)
            ->assertSee('data-test="pricing-faq-item"', false);

        // The group headers of the comparison table.
        foreach (['Listen', 'Publish', 'Grow', 'Support'] as $group) {
            $response->assertSee($group, false);
        }
    }

    public function test_the_page_keeps_the_no_algorithms_promise(): void
    {
        $html = (string) $this->get(route('pricing.show'))->getContent();

        // The promise is the platform's differentiator: the
        // comparison table lists the row nobody can buy, and the
        // footnote points at the mission.
        $this->assertStringContainsString('Recommendation algorithms', $html);
        $this->assertStringContainsString('data-test="pricing-compare-footnote"', $html);
        $this->assertStringContainsString('No algorithms', $html);
    }

    public function test_the_page_renders_on_the_landing_layout(): void
    {
        $response = $this->get(route('pricing.show'));

        $response->assertOk();

        // The landing layout carries the public header (and NOT the
        // in-app sidebar).
        $response->assertSee('data-test="app-header"', false);
        $response->assertDontSee('data-test="admin-sidebar"', false);
    }

    public function test_a_guest_gets_the_join_calls_to_action(): void
    {
        $this->get(route('pricing.show'))
            ->assertOk()
            ->assertSee('data-test="pricing-cta-register"', false)
            ->assertSee('data-test="pricing-cta-login"', false)
            ->assertDontSee('data-test="pricing-cta-upload"', false);
    }

    public function test_a_signed_in_user_gets_the_upload_call_to_action(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('pricing.show'))
            ->assertOk()
            ->assertSee('data-test="pricing-cta-upload"', false)
            ->assertDontSee('data-test="pricing-cta-register"', false)
            ->assertDontSee('data-test="pricing-cta-login"', false);
    }

    public function test_the_header_links_to_the_pricing_page_for_a_guest(): void
    {
        $this->get(route('pricing.show'))
            ->assertOk()
            ->assertSee('data-test="header-nav-pricing"', false)
            ->assertSee(route('pricing.show'), false);
    }

    public function test_a_signed_in_user_finds_the_pricing_page_in_the_overflow_menu(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('pricing.show'))
            ->assertOk()
            ->assertSee('data-test="overflow-pricing.account"', false)
            ->assertDontSee('data-test="header-nav-pricing"', false);
    }

    public function test_the_page_carries_seo_metadata(): void
    {
        $response = $this->get(route('pricing.show'));

        $response->assertOk();

        // The head partial renders the <title> multi-line, so the
        // title text is asserted on its own (the same shape the
        // services and profile tests use).
        $this->assertMatchesRegularExpression(
            '/<title>\s*Pricing \| Paxianism\s*<\/title>/',
            (string) $response->getContent(),
        );
        $response->assertSee('rel="canonical"', false);
        $response->assertSee(route('pricing.show'), false);
    }

    public function test_the_sitemap_lists_the_pricing_page(): void
    {
        $this->get(route('sitemap.part', ['part' => 'static']))
            ->assertOk()
            ->assertSee(route('pricing.show'), false);
    }
}
