<?php

declare(strict_types=1);

namespace Tests\Feature\Layout;

use App\Http\Middleware\EnsureUserIsEnabled;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A SUSPENDED account must not keep working from an open page.
 *
 * `App\Http\Middleware\EnsureUserIsEnabled` is appended to the `web`
 * group, so it covers every cookie-based page. The Livewire update
 * endpoint does NOT go through the `web` group, so the middleware was
 * not re-applied there -- a suspended account kept posting from a tab
 * that was already open.
 *
 * The fix is `Livewire::addPersistentMiddleware()` in the
 * `AppServiceProvider`: Livewire re-applies the persistent
 * middleware of the ORIGINAL route on every update request.
 */
class SuspendedAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_suspension_check_is_persisted_for_livewire_requests(): void
    {
        $persistent = Livewire::getPersistentMiddleware();

        $this->assertContains(
            EnsureUserIsEnabled::class,
            $persistent,
            'The suspension check must be re-applied on every Livewire update request,'
            .' otherwise a suspended account keeps posting from an open tab.',
        );
    }

    public function test_the_suspension_check_runs_on_a_normal_request(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/')->assertOk();

        $user->disable();

        $this->actingAs($user)
            ->get('/')
            ->assertRedirect(route('login'));
    }
}
