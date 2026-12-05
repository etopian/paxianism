<?php

declare(strict_types=1);

namespace Tests\Feature\Personas;

use App\Actions\Personas\CreatePersona;
use App\Livewire\Header\OverflowMenu;
use App\Livewire\Personas\Banner;
use App\Livewire\Personas\Index;
use App\Models\Persona;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The "acting as" banner (`App\Livewire\Personas\Banner` +
 * `resources/views/livewire/personas/banner.blade.php`).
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
        $html = (string) Livewire::test(Banner::class)->html();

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

    /**
     * Switching the persona from the personas page must update the
     * header WITHOUT a page reload.
     */
    public function test_switching_the_persona_dispatches_the_event_the_banner_listens_for(): void
    {
        $user = User::factory()->create();
        $persona = (new CreatePersona)->handle($user, ['name' => 'The Midnight Echoes']);

        $this->actingAs($user);
        PersonaTest::actAs($user);

        Livewire::test(Index::class)
            ->call('activate', $persona->id)
            ->assertDispatched('persona-changed', name: 'The Midnight Echoes');
    }

    public function test_the_banner_re_renders_with_the_new_persona_when_the_event_arrives(): void
    {
        $user = User::factory()->create();
        $persona = (new CreatePersona)->handle($user, ['name' => 'The Midnight Echoes']);

        $this->actingAs($user);
        PersonaTest::actAs($user);

        // Nothing to show yet: the account acts as its default
        // persona.
        $banner = Livewire::test(Banner::class)
            ->assertDontSeeHtml('data-test="persona-banner"');

        // The switch happens in ANOTHER component; the banner hears
        // about it through the event and re-reads the session on
        // the re-render.
        $user->setActivePersona($persona);

        $banner->dispatch('persona-changed')
            ->assertSeeHtml('data-test="persona-banner"')
            ->assertSee('The Midnight Echoes');
    }

    /**
     * The account menu (the right dropdown) names the acting
     * persona too, so it has to follow a switch as well.
     */
    public function test_the_account_menu_re_renders_with_the_new_persona(): void
    {
        $user = User::factory()->create();
        $persona = (new CreatePersona)->handle($user, ['name' => 'The Midnight Echoes']);

        $this->actingAs($user);
        PersonaTest::actAs($user);

        $menu = Livewire::test(OverflowMenu::class)
            ->assertDontSee('The Midnight Echoes');

        $user->setActivePersona($persona);

        $menu->dispatch('persona-changed')
            ->assertSeeHtml('data-test="overflow-persona-page"')
            ->assertSee('The Midnight Echoes');
    }

    public function test_the_account_menu_is_closed_to_a_guest(): void
    {
        // The header only renders the popup for a signed-in
        // account; a hand-crafted Livewire request must not get it
        // either. The harness turns the mount() abort into the
        // rendered 403 page instead of throwing.
        Livewire::test(OverflowMenu::class)
            ->assertSee('Forbidden');
    }
}
