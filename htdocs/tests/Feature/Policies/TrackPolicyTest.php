<?php

declare(strict_types=1);

namespace Tests\Feature\Policies;

use App\Enums\PersonaRole;
use App\Enums\UserPermission;
use App\Livewire\Actions\ToggleTrackLike;
use App\Models\Like;
use App\Models\Persona;
use App\Models\PersonaMember;
use App\Models\Track;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Tests\Support\AdminTest;
use Tests\Support\PersonaTest;

/**
 * The four scenarios of `TrackPolicy`.
 *
 * The track belongs to a PERSONA, so the ownership question is asked
 * about the persona's team -- not about the account that uploaded it.
 */
class TrackPolicyTest extends PolicyTestCase
{
    public function test_a_manager_of_the_publishing_persona_may_manage_the_track(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $track = Track::factory()->for($persona)->create();

        $this->assertAllows($owner, 'update', $track);
        $this->assertAllows($owner, 'delete', $track);
        $this->assertAllows($owner, 'viewStats', $track);
    }

    public function test_a_signed_in_stranger_may_not_manage_the_track(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $track = Track::factory()->for($persona)->create();

        $stranger = $this->userWithoutPermissions();

        $this->assertDenies($stranger, 'update', $track);
        $this->assertDenies($stranger, 'delete', $track);
        $this->assertDenies($stranger, 'viewStats', $track);
    }

    public function test_a_super_admin_is_not_a_manager_of_somebody_elses_persona(): void
    {
        // There is NO blanket super-admin bypass: a platform
        // administrator is not a member of the persona, and the
        // persona's content is not the platform's.
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $track = Track::factory()->for($persona)->create();

        $this->assertDenies($this->superAdmin(), 'delete', $track);
        $this->assertDenies($this->superAdmin(), 'update', $track);
    }

    public function test_a_public_track_is_visible_to_everybody_and_a_private_one_only_to_its_managers(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $public = Track::factory()->for($persona)->create(['is_public' => true]);
        $private = Track::factory()->for($persona)->create(['is_public' => false]);

        $stranger = $this->userWithoutPermissions();

        $this->assertAllows($stranger, 'view', $public);
        $this->assertDenies($stranger, 'view', $private);
        $this->assertAllows($owner, 'view', $private);
    }

    public function test_the_social_abilities_answer_for_a_guest_instead_of_throwing(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $public = Track::factory()->for($persona)->create(['is_public' => true]);
        $private = Track::factory()->for($persona)->create(['is_public' => false]);

        // The ability is about the RECORD ("is the track visible?"),
        // so it has to be CALLABLE for a guest -- otherwise the gate
        // throws instead of answering.
        $this->assertTrue(Gate::forUser(null)->allows('like', $public));
        $this->assertTrue(Gate::forUser(null)->allows('repost', $public));
        $this->assertTrue(Gate::forUser(null)->allows('queue', $public));
        $this->assertTrue(Gate::forUser(null)->allows('listen', $public));

        // A private track is not visible to a guest.
        $this->assertFalse(Gate::forUser(null)->allows('like', $private));
        $this->assertFalse(Gate::forUser(null)->allows('queue', $private));
    }

    public function test_a_guest_cannot_like_a_track(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $track = Track::factory()->for($persona)->create();

        // The ACCOUNT may not like anything: a like belongs to a
        // persona, and a guest has none. The action is a no-op.
        $before = Like::query()->count();

        (new ToggleTrackLike)->toggle($track);

        $this->assertSame($before, Like::query()->count());
    }

    public function test_a_blocked_persona_hides_its_tracks_from_the_public(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $track = Track::factory()->for($persona)->create();

        $persona->forceFill(['blocked_at' => now()])->save();
        $track->refresh();

        $this->assertDenies($this->userWithoutPermissions(), 'view', $track);
        // The managers keep access -- they have to see why their
        // content vanished from the feeds.
        $this->assertAllows($owner, 'view', $track);
    }

    public function test_only_the_holders_of_the_permission_may_promote_a_track(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $track = Track::factory()->for($persona)->create();

        $this->assertDenies($owner, 'promote', $track);

        $promoter = $this->userWith([UserPermission::PromoteTracks]);
        $this->assertAllows($promoter, 'promote', $track);
    }

    public function test_a_private_track_can_never_be_promoted(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $track = Track::factory()->for($persona)->create(['is_public' => false]);

        $promoter = $this->userWith([UserPermission::PromoteTracks]);

        // The front page renders the card (title, cover, uploader),
        // so a private track there would leak what its owner asked
        // to keep private.
        $this->assertDenies($promoter, 'promote', $track);
    }

    public function test_replacing_the_audio_needs_the_permission_on_top_of_the_role(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $track = Track::factory()->for($persona)->create();

        $this->assertDenies($owner, 'replaceAudio', $track);

        $artist = $this->userWith([UserPermission::ReuploadTracks]);
        $this->assertDenies($artist, 'replaceAudio', $track);

        // The persona's owner WITH the permission may replace it.
        $owner->addRole(AdminTest::roleWith('re-uploader', [UserPermission::ReuploadTracks])->name);
        $owner->refresh();

        $this->assertAllows($owner, 'replaceAudio', $track);
    }

    public function test_a_contributor_manages_only_the_tracks_they_uploaded(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $contributor = User::factory()->create();
        PersonaMember::create([
            'persona_id' => $persona->id,
            'user_id' => $contributor->id,
            'role' => PersonaRole::Contributor,
            'status' => PersonaMember::STATUS_ACTIVE,
            'joined_at' => now(),
        ]);

        $mine = Track::factory()->for($persona)->create(['uploaded_by' => $contributor->id]);
        $theirs = Track::factory()->for($persona)->create();

        $this->assertAllows($contributor, 'update', $mine);
        $this->assertDenies($contributor, 'update', $theirs);
    }

    public function test_the_library_is_open_to_every_signed_in_account(): void
    {
        $this->assertAllows($this->userWithoutPermissions(), 'viewAny', Track::class);
    }
}
