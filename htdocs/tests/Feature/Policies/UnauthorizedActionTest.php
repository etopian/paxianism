<?php

declare(strict_types=1);

namespace Tests\Feature\Policies;

use App\Livewire\Actions\DeleteTrack;
use App\Livewire\Actions\PostComment;
use App\Livewire\Actions\ToggleTrackLike;
use App\Livewire\Playlists\Edit;
use App\Livewire\Tracks\Show;
use App\Models\Comment;
use App\Models\Like;
use App\Models\Playlist;
use App\Models\Track;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\PersonaTest;

/**
 * The "wrong user changes nothing" tests.
 *
 * A Livewire action is a PUBLIC method: anybody may call it over
 * HTTP, with any argument. The policy is what stops the call, so
 * these tests do exactly what a hostile browser would do -- take a
 * record that belongs to somebody else and try to change it.
 *
 * The rule of the layer: the POLICY decides, the component reacts.
 * A mutation that is refused either does nothing at all (the
 * historical silent no-op) or throws an `AuthorizationException` --
 * never a partial write.
 */
class UnauthorizedActionTest extends PolicyTestCase
{
    public function test_a_stranger_cannot_delete_a_track(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $track = Track::factory()->for($persona)->create();

        $stranger = $this->userWithoutPermissions();
        $this->actingAs($stranger);

        try {
            (new DeleteTrack)->delete($track);
            $this->fail('The action should have refused to delete the track.');
        } catch (AuthorizationException) {
            // Expected.
        }

        $this->assertDatabaseHas('tracks', ['id' => $track->id]);
    }

    public function test_a_stranger_cannot_delete_somebody_elses_comment(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $track = Track::factory()->for($persona)->create();

        $comment = Comment::create([
            'track_id' => $track->id,
            'persona_id' => $persona->id,
            'body' => 'hello',
        ]);

        $stranger = $this->userWithoutPermissions();
        $this->actingAs($stranger);

        Livewire::test(Show::class, ['persona' => $persona, 'track' => $track])
            ->call('deleteComment', $comment->id);

        $this->assertDatabaseHas('comments', ['id' => $comment->id]);
    }

    public function test_a_guest_cannot_post_a_comment(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $track = Track::factory()->for($persona)->create();

        $this->expectException(ValidationException::class);

        (new PostComment)->post($track, 'hello');
    }

    public function test_a_like_is_filed_under_the_acting_persona_never_under_another_one(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $track = Track::factory()->for($persona)->create();

        $stranger = $this->userWithoutPermissions();
        $this->actingAs($stranger);

        (new ToggleTrackLike)->toggle($track);

        // The like belongs to the persona that ACTED -- the
        // stranger's own -- and never to the persona that published
        // the track.
        $like = Like::query()->firstOrFail();

        $this->assertNotSame($persona->id, $like->persona_id);
        $this->assertSame($stranger->activePersona()->id, $like->persona_id);
    }

    public function test_a_stranger_cannot_edit_a_playlist(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $playlist = Playlist::factory()->for($persona)->create([
            'title' => 'The original title',
        ]);

        $stranger = $this->userWithoutPermissions();
        $this->actingAs($stranger);

        // The editor itself refuses to open: the policy answers
        // "no", so the component reacts with a 403.
        Livewire::test(Edit::class, [
            'playlist' => $playlist,
            'persona' => $persona,
        ])->assertForbidden();

        $this->assertSame('The original title', $playlist->fresh()->title);
    }

    public function test_the_owner_of_a_playlist_may_edit_it(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $playlist = Playlist::factory()->for($persona)->create([
            'title' => 'The original title',
        ]);

        $this->actingAs($owner);

        Livewire::test(Edit::class, [
            'playlist' => $playlist,
            'persona' => $persona,
        ])
            ->set('title', 'A new title')
            ->call('save');

        $this->assertSame('A new title', $playlist->fresh()->title);
    }
}
