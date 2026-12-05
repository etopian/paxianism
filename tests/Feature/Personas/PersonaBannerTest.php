<?php

declare(strict_types=1);

namespace Tests\Feature\Personas;

use App\Actions\Personas\CreatePersona;
use App\Models\Persona;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The "acting as" banner (`resources/views/components/persona-banner.blade.php`).
 *
 * It names the identity every public action is attributed to, so it
 * has to be VISIBLE -- and it has to wear the site's palette: the
 * zinc neutrals and the ROSE accent, in light AND in dark mode.
 * The banner is the only amber surface left in the app, and it
 * clashed with everything around it.
 */
class PersonaBannerTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_banner_names_the_persona_the_account_is_acting_as(): void
    {
        $user = User::factory()->create();
        $persona = (new CreatePersona)->handle($user, ['name' => 'The Midnight Echoes']);

        $this->actingAs($user);
        PersonaTest::actAs($user, $persona);

        $html = (string) $this->get(route('personas.index'))->getContent();

        $this->assertStringContainsString('data-test="persona-banner"', $html);
        $this->assertStringContainsString('The Midnight Echoes', $html);
    }

    public function test_the_banner_is_hidden_for_the_default_persona(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);
        PersonaTest::actAs($user);

        $html = (string) $this->get(route('personas.index'))->getContent();

        $this->assertStringNotContainsString('data-test="persona-banner"', $html);
    }

    public function test_the_banner_sits_inside_the_app_header(): void
    {
        $user = User::factory()->create();
        $persona = (new CreatePersona)->handle($user, ['name' => 'The Midnight Echoes']);

        $this->actingAs($user);
        PersonaTest::actAs($user, $persona);

        $html = (string) $this->get(route('personas.index'))->getContent();

        $header = strpos($html, 'data-test="app-header"');
        $banner = strpos($html, 'data-test="persona-banner"');
        $close = strpos($html, '</header>');

        $this->assertNotFalse($header);
        $this->assertNotFalse($banner);
        $this->assertNotFalse($close);

        // INSIDE the header, not a sibling of it. The in-app layout
        // makes the body a Flux grid (it has a `<flux:main>` child),
        // and a grid item that declares no area is auto-placed --
        // so a banner outside the header landed in the SIDEBAR
        // column instead of at the top of the page.
        $this->assertGreaterThan($header, $banner);
        $this->assertLessThan($close, $banner);
    }

    public function test_the_banner_wears_the_rose_accent_in_light_and_dark_mode(): void
    {
        $user = User::factory()->create();
        $persona = (new CreatePersona)->handle($user, ['name' => 'The Midnight Echoes']);

        $this->actingAs($user);
        PersonaTest::actAs($user, $persona);

        // The component on its own -- the rest of the page has its
        // own amber surfaces (the pinned badge, the promoted
        // badge), and this test is about the banner.
        $html = (string) view('components.persona-banner')->render();

        // The surface: a rose tint in light mode, a deep rose in
        // dark mode.
        $this->assertStringContainsString('bg-rose-50', $html);
        $this->assertStringContainsString('dark:bg-rose-950/60', $html);

        // The links and the button follow the accent too.
        $this->assertStringContainsString('decoration-rose-400', $html);
        $this->assertStringContainsString('dark:decoration-rose-500', $html);
        $this->assertStringContainsString('border-rose-300', $html);
        $this->assertStringContainsString('dark:border-rose-800', $html);

        // No amber survives -- the banner is part of the site's
        // palette now.
        $this->assertStringNotContainsString('amber', $html);
    }
}
