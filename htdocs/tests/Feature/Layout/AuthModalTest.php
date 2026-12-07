<?php

declare(strict_types=1);

namespace Tests\Feature\Layout;

use App\Livewire\Auth\AuthModal;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The "sign in to continue" modal.
 *
 * A visitor who has NOT signed in yet clicks a control that needs
 * an account -- the heart on a track card, the repost button, the
 * follow button -- and gets the modal instead of a button that
 * silently does nothing.
 *
 * The contract has three parts:
 *   1. the BUTTON carries `data-auth-required="<reason>"` and no
 *      `wire:click` (a guest's click must not reach the server),
 *   2. ONE delegated listener in `resources/js/auth-required.js`
 *      turns that click into the `auth-required` window event,
 *   3. the MODAL listens for that event and opens itself.
 */
class AuthModalTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_modal_is_mounted_on_the_public_layout(): void
    {
        $this->get(route('stream.index'))
            ->assertOk()
            ->assertSee('data-test="auth-modal"', false);
    }

    public function test_the_modal_offers_the_two_ways_in(): void
    {
        $html = Livewire::test(AuthModal::class)->html();

        $this->assertStringContainsString('data-test="auth-modal-register"', $html);
        $this->assertStringContainsString('data-test="auth-modal-login"', $html);
        $this->assertStringContainsString(route('register'), $html);
        $this->assertStringContainsString(route('login'), $html);
    }

    public function test_the_modal_opens_with_a_reason(): void
    {
        Livewire::test(AuthModal::class)
            ->call('show', 'like')
            ->assertSet('open', true)
            ->assertSet('reason', 'like')
            ->assertSee('Sign in to like this track.');
    }

    public function test_the_modal_closes(): void
    {
        Livewire::test(AuthModal::class)
            ->call('show', 'like')
            ->call('close')
            ->assertSet('open', false)
            ->assertSet('reason', '');
    }

    public function test_a_guest_gets_a_sign_in_prompt_instead_of_a_dead_like_button(): void
    {
        $track = Track::factory()->create();

        $html = (string) $this->get(route('tracks.show', [
            'persona' => $track->persona->slug,
            'track' => $track->slug,
        ]))->assertOk()->getContent();

        $this->assertStringContainsString(
            'data-auth-required="like"',
            $html,
            'A guest must get the sign-in prompt on the like button.',
        );
        $this->assertStringContainsString(
            'data-auth-required="follow"',
            $html,
            'A guest must get the sign-in prompt on the follow button.',
        );
    }

    public function test_a_guest_gets_a_sign_in_prompt_on_the_track_card(): void
    {
        $track = Track::factory()->create();

        // The front page shows the PROMOTED tracks to a guest, so
        // the card is asserted on the profile of the artist.
        $html = (string) $this->get(route('persona.show', [
            'persona' => $track->persona->slug,
        ]))->assertOk()->getContent();

        $this->assertStringContainsString(
            'data-auth-required="like"',
            $html,
            'A guest must get the sign-in prompt on the card\'s like button.',
        );
        $this->assertStringContainsString(
            'data-auth-required="repost"',
            $html,
            'A guest must get the sign-in prompt on the card\'s repost button.',
        );
    }

    public function test_a_signed_in_user_likes_the_track_for_real(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->create();

        $html = (string) $this->actingAs($user)
            ->get(route('tracks.show', [
                'persona' => $track->persona->slug,
                'track' => $track->slug,
            ]))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString(
            'data-auth-required="like"',
            $html,
            'A signed-in user must not be asked to sign in.',
        );
        $this->assertStringContainsString(
            'wire:click="toggleLike',
            $html,
            'A signed-in user must get the real like action.',
        );
    }

    public function test_the_listener_is_one_delegated_capture_phase_handler(): void
    {
        $source = (string) file_get_contents(base_path('resources/js/auth-required.js'));

        $this->assertStringContainsString(
            "document.addEventListener('click'",
            $source,
            'One delegated listener must handle every guest-gated control.',
        );
        $this->assertStringContainsString(
            "'[data-auth-required]'",
            $source,
            'The listener must look for the data-auth-required marker.',
        );
        $this->assertStringContainsString(
            '}, true);',
            $source,
            'The listener must run in the CAPTURE phase, so the button\'s own handler never fires.',
        );
        $this->assertStringContainsString(
            "new CustomEvent('auth-required'",
            $source,
            'The listener must dispatch the auth-required window event.',
        );

        // ... and it is registered from the app entry point.
        $app = (string) file_get_contents(base_path('resources/js/app.js'));

        $this->assertStringContainsString(
            "import { registerAuthRequiredListener } from './auth-required.js';",
            $app,
        );
        $this->assertStringContainsString(
            'registerAuthRequiredListener();',
            $app,
        );
    }

    public function test_the_modal_listens_for_the_window_event(): void
    {
        $view = (string) file_get_contents(
            base_path('resources/views/livewire/auth/auth-modal.blade.php'),
        );

        $this->assertStringContainsString(
            'x-on:auth-required.window=',
            $view,
            'The modal must listen for the auth-required window event.',
        );
        // The scope lives in a bundled module (the CSP-safe build
        // of Alpine cannot read a function body in an attribute),
        // so the call to the server lives THERE.
        $module = (string) file_get_contents(base_path('resources/js/modals.js'));

        $this->assertStringContainsString(
            '$wire.show(',
            $module,
            'The window event must open the modal.',
        );
    }
}
