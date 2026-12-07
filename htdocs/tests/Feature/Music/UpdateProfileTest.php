<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Actions\UpdateProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The ACCOUNT settings action.
 *
 * UpdateProfile only touches the private half of the identity
 * (name, email). Everything the public sees -- display name, bio,
 * location, avatar, banner -- belongs to a persona and is covered
 * by UpdatePersonaTest.
 */
class UpdateProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_updates_name(): void
    {
        $user = User::factory()->create(['name' => 'Old Name']);

        (new UpdateProfile)->update($user, ['name' => 'New Name']);

        $this->assertSame('New Name', $user->fresh()->name);
    }

    public function test_email_change_resets_verification(): void
    {
        $user = User::factory()->create([
            'email' => 'old@example.com',
            'email_verified_at' => now(),
        ]);

        (new UpdateProfile)->update($user, ['email' => 'new@example.com']);

        $user = $user->fresh();
        $this->assertSame('new@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_no_changes_does_not_write(): void
    {
        $user = User::factory()->create([
            'name' => 'Same',
            'email' => 'same@example.com',
        ]);
        $updatedAt = $user->updated_at;

        // Update only fields that are already equal to the user's
        // current values. Action should detect no diff and skip save.
        (new UpdateProfile)->update($user, [
            'name' => 'Same',
            'email' => 'same@example.com',
        ]);

        // Refresh and check that updated_at hasn't moved.
        $this->assertSame(
            $updatedAt->toDateTimeString(),
            $user->fresh()->updated_at->toDateTimeString(),
        );
    }

    public function test_the_action_does_not_touch_the_persona_profile(): void
    {
        // Bio / location / avatar / banner are PERSONA fields --
        // handing them to the account action must not write them
        // anywhere.
        $user = User::factory()->create();
        $persona = PersonaTest::personaOf($user);

        (new UpdateProfile)->update($user, [
            'bio' => 'Hello world',
            'location' => 'Brooklyn, NY',
        ]);

        $this->assertNull($persona->fresh()->bio);
        $this->assertNull($persona->fresh()->location);
    }
}
