<?php

declare(strict_types=1);

namespace Tests\Feature\Policies;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\Support\AdminTest;
use Tests\TestCase;

/**
 * The base of every policy test.
 *
 * The audit asked for FOUR scenarios per ability:
 *
 *  1. the account that holds the permission may do it;
 *  2. the account that does NOT hold it may not -- even when it owns
 *     the record;
 *  3. the OWNER may do it (the ownership rule);
 *  4. a signed-in stranger may not, and the record is left untouched.
 *
 * The fourth scenario is the important one for a Livewire component:
 * the check is not a button that hides itself, the ACTION refuses.
 * The helpers below make that a single line.
 *
 * NOTE: there is no blanket super-admin bypass in this application
 * (see `App\Policies\Policy`), so a super admin is just another
 * account here -- an ability that is owner-only stays owner-only
 * for a super admin. The admin plane's abilities (`UserPolicy`,
 * `RolePolicy`) are the ones a super admin passes.
 */
abstract class PolicyTestCase extends TestCase
{
    use RefreshDatabase;

    /**
     * An account that holds the given permissions (and nothing else).
     *
     * @param  array<int, UserPermission>  $permissions
     */
    protected function userWith(array $permissions): User
    {
        return AdminTest::withPermissions($permissions);
    }

    /**
     * An account with no platform permission at all.
     */
    protected function userWithoutPermissions(): User
    {
        return AdminTest::withPermissions([]);
    }

    /**
     * An account that holds the root role.
     */
    protected function superAdmin(): User
    {
        $user = User::factory()->create();
        $user->addRole(UserRole::SuperAdmin->value);

        return $user->refresh();
    }

    /**
     * Whether the actor may perform the ability on the subject.
     */
    protected function allows(User $actor, string $ability, mixed $subject): bool
    {
        return Gate::forUser($actor)->allows($ability, $subject);
    }

    /**
     * Assert that the actor may perform the ability.
     */
    protected function assertAllows(User $actor, string $ability, mixed $subject): void
    {
        $this->assertTrue(
            $this->allows($actor, $ability, $subject),
            sprintf('Expected "%s" to be allowed for the actor.', $ability),
        );
    }

    /**
     * Assert that the actor may NOT perform the ability.
     */
    protected function assertDenies(User $actor, string $ability, mixed $subject): void
    {
        $this->assertFalse(
            $this->allows($actor, $ability, $subject),
            sprintf('Expected "%s" to be denied for the actor.', $ability),
        );
    }
}
