<?php

declare(strict_types=1);

namespace Tests\Feature\Policies;

use App\Enums\PersonaRole;
use App\Enums\UserPermission;
use App\Models\Persona;
use App\Models\PersonaMember;
use App\Models\Track;
use App\Models\User;
use Tests\Support\AdminTest;
use Tests\Support\PersonaTest;

/**
 * The four scenarios of `PersonaPolicy`.
 *
 * The persona carries its OWN role ladder (owner / admin / editor /
 * contributor / analyst), and the `manage-personas` PERMISSION is a
 * second dimension on top of it.
 */
class PersonaPolicyTest extends PolicyTestCase
{
    public function test_the_owner_may_manage_the_persona(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        // The manage page asks for the `manage-personas`
        // permission ON TOP of the role.
        $owner->addRole(AdminTest::roleWith('persona-manager', [UserPermission::ManagePersonas])->name);
        $owner->refresh();

        $this->assertAllows($owner, 'update', $persona);
        $this->assertAllows($owner, 'publish', $persona);
        $this->assertAllows($owner, 'manageTeam', $persona);
        $this->assertAllows($owner, 'transferOwnership', $persona);
        $this->assertAllows($owner, 'delete', $persona);
    }

    public function test_the_owner_may_not_edit_the_profile_without_the_permission(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        // The manage page (the full identity editor) asks for the
        // `manage-personas` permission ON TOP of the role.
        $this->assertDenies($owner, 'update', $persona);

        // The profile page's inline editor asks for the ROLE only.
        $this->assertAllows($owner, 'editProfile', $persona);
    }

    public function test_a_signed_in_stranger_may_not_manage_the_persona(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $stranger = $this->userWithoutPermissions();

        $this->assertDenies($stranger, 'update', $persona);
        $this->assertDenies($stranger, 'editProfile', $persona);
        $this->assertDenies($stranger, 'publish', $persona);
        $this->assertDenies($stranger, 'manageTeam', $persona);
        $this->assertDenies($stranger, 'activate', $persona);
    }

    public function test_the_account_with_the_permission_may_create_a_persona(): void
    {
        $this->assertDenies($this->userWithoutPermissions(), 'create', Persona::class);

        $manager = $this->userWith([UserPermission::ManagePersonas]);
        $this->assertAllows($manager, 'create', Persona::class);
    }

    public function test_an_editor_may_publish_but_not_manage_the_team(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $editor = User::factory()->create();
        PersonaMember::create([
            'persona_id' => $persona->id,
            'user_id' => $editor->id,
            'role' => PersonaRole::Editor,
            'status' => PersonaMember::STATUS_ACTIVE,
            'joined_at' => now(),
        ]);

        $this->assertAllows($editor, 'publish', $persona);
        $this->assertAllows($editor, 'editProfile', $persona);
        $this->assertDenies($editor, 'manageTeam', $persona);
        $this->assertDenies($editor, 'transferOwnership', $persona);
    }

    public function test_only_a_moderator_may_block_a_persona(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $this->assertDenies($owner, 'block', $persona);
        $this->assertDenies($this->userWithoutPermissions(), 'block', $persona);

        $moderator = $this->userWith([UserPermission::ModerateContent]);
        $this->assertAllows($moderator, 'block', $persona);
        $this->assertAllows($moderator, 'block', Persona::class);
    }

    public function test_only_an_account_manager_may_put_an_account_on_a_team(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $this->assertDenies($owner, 'assignMember', $persona);

        $manager = $this->userWith([UserPermission::ManageUsers]);
        $this->assertAllows($manager, 'assignMember', $persona);
    }

    public function test_a_blocked_persona_is_hidden_from_the_public(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $this->assertAllows($this->userWithoutPermissions(), 'view', $persona);

        $persona->forceFill(['blocked_at' => now()])->save();

        $this->assertDenies($this->userWithoutPermissions(), 'view', $persona);
        // The managers keep access -- they have to see why their
        // content vanished from the feeds.
        $this->assertAllows($owner, 'view', $persona);
        // So does a moderator reviewing the block.
        $this->assertAllows($this->userWith([UserPermission::ModerateContent]), 'view', $persona);
    }

    public function test_a_blocked_persona_gains_no_new_followers(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $persona->forceFill(['blocked_at' => now()])->save();

        $this->assertDenies($this->userWithoutPermissions(), 'follow', $persona);
    }

    public function test_a_track_of_a_blocked_persona_is_hidden(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $track = Track::factory()->for($persona)->create();

        $persona->forceFill(['blocked_at' => now()])->save();
        $track->refresh();

        $this->assertDenies($this->userWithoutPermissions(), 'view', $track);
    }
}
