<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Livewire\Admin\Users;
use App\Models\User;
use Database\Seeders\LaratrustSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The guard of the admin panel.
 *
 * The panel is gated by the `view-admin` PERMISSION. The route
 * carries `EnsureUserCanAccessAdmin`, but a Livewire component does
 * NOT re-run the route's middleware on every update -- so every admin
 * component asks for the `view-admin` gate in its `mount()` (see
 * `App\Concerns\RequiresAdminAccess`).
 *
 * Without that, an administrator whose permission was revoked kept
 * the open panel and could keep working in it.
 */
class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(LaratrustSeeder::class);
    }

    public function test_an_account_without_the_permission_cannot_mount_an_admin_component(): void
    {
        $listener = User::factory()->create();
        $listener->addRole(UserRole::Listener->value);
        $listener = $listener->refresh();

        Livewire::actingAs($listener)
            ->test(Users::class)
            ->assertForbidden();
    }

    public function test_a_guest_cannot_mount_an_admin_component(): void
    {
        Livewire::test(Users::class)
            ->assertForbidden();
    }
}
