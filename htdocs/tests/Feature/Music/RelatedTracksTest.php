<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Actions\AddRelatedTrack;
use App\Livewire\Actions\RemoveRelatedTrack;
use App\Models\Track;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The RELATED TRACKS data layer: the self-referencing pivot, the
 * relations and the two actions that write it.
 *
 * The pair is ORIENTED: the HOST track carries the block, the
 * related track is listed in it. The relation belongs to the
 * artist -- only a manager of the host track may write it -- and a
 * track the actor may not see must never be related (the sidebar
 * block renders its title and its cover).
 */
class RelatedTracksTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_related_track_is_attached_to_the_host_track(): void
    {
        $owner = User::factory()->create();
        $host = $this->makeTrack($owner, 'Host track');
        $related = $this->makeTrack($owner, 'Related track');

        $this->actingAs($owner);

        $this->assertTrue((new AddRelatedTrack)->add($owner, $host, $related));

        $this->assertDatabaseHas('related_tracks', [
            'track_id' => $host->id,
            'related_track_id' => $related->id,
            'position' => 1,
        ]);

        // The relation reads back on both sides.
        $this->assertSame(
            [$related->id],
            $host->relatedTracks()->pluck('tracks.id')->map(fn ($id): int => (int) $id)->all(),
        );
        $this->assertSame(
            [$host->id],
            $related->relatedTo()->pluck('tracks.id')->map(fn ($id): int => (int) $id)->all(),
        );
    }

    public function test_the_related_tracks_keep_their_order(): void
    {
        $owner = User::factory()->create();
        $host = $this->makeTrack($owner, 'Host track');
        $first = $this->makeTrack($owner, 'First');
        $second = $this->makeTrack($owner, 'Second');
        $third = $this->makeTrack($owner, 'Third');

        $this->actingAs($owner);

        (new AddRelatedTrack)->add($owner, $host, $first);
        (new AddRelatedTrack)->add($owner, $host, $second);
        (new AddRelatedTrack)->add($owner, $host, $third);

        $this->assertSame(
            [$first->id, $second->id, $third->id],
            $host->relatedTracks()->pluck('tracks.id')->map(fn ($id): int => (int) $id)->all(),
        );
    }

    public function test_the_same_pair_twice_is_a_no_op(): void
    {
        $owner = User::factory()->create();
        $host = $this->makeTrack($owner);
        $related = $this->makeTrack($owner);

        $this->actingAs($owner);

        $this->assertTrue((new AddRelatedTrack)->add($owner, $host, $related));
        $this->assertFalse((new AddRelatedTrack)->add($owner, $host, $related));

        $this->assertSame(1, $host->relatedTracks()->count());
    }

    public function test_a_track_is_never_related_to_itself(): void
    {
        $owner = User::factory()->create();
        $track = $this->makeTrack($owner);

        $this->actingAs($owner);

        $this->assertFalse((new AddRelatedTrack)->add($owner, $track, $track));

        $this->assertDatabaseCount('related_tracks', 0);
    }

    public function test_a_stranger_cannot_relate_a_track_to_somebody_elses(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $host = $this->makeTrack($owner);
        $related = $this->makeTrack($stranger);

        $this->actingAs($stranger);

        $this->expectException(AuthorizationException::class);

        try {
            (new AddRelatedTrack)->add($stranger, $host, $related);
        } finally {
            $this->assertDatabaseCount('related_tracks', 0);
        }
    }

    public function test_a_guest_cannot_relate_a_track(): void
    {
        $owner = User::factory()->create();
        $host = $this->makeTrack($owner);
        $related = $this->makeTrack($owner);

        $this->expectException(AuthorizationException::class);

        try {
            (new AddRelatedTrack)->add(null, $host, $related);
        } finally {
            $this->assertDatabaseCount('related_tracks', 0);
        }
    }

    public function test_a_private_track_of_somebody_else_is_never_related(): void
    {
        // The sidebar block renders the related track's title and
        // its cover -- a private track of a stranger must not leak
        // through it.
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $host = $this->makeTrack($owner);
        $private = $this->makeTrack($stranger, 'Secret track', ['is_public' => false]);

        $this->actingAs($owner);

        $this->expectException(AuthorizationException::class);

        try {
            (new AddRelatedTrack)->add($owner, $host, $private);
        } finally {
            $this->assertDatabaseCount('related_tracks', 0);
        }
    }

    public function test_a_related_track_is_detached(): void
    {
        $owner = User::factory()->create();
        $host = $this->makeTrack($owner);
        $related = $this->makeTrack($owner);

        $this->actingAs($owner);

        (new AddRelatedTrack)->add($owner, $host, $related);

        $this->assertTrue((new RemoveRelatedTrack)->remove($owner, $host, $related));
        $this->assertDatabaseCount('related_tracks', 0);

        // Detaching twice is a no-op.
        $this->assertFalse((new RemoveRelatedTrack)->remove($owner, $host, $related));
    }

    public function test_a_stranger_cannot_detach_a_related_track(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $host = $this->makeTrack($owner);
        $related = $this->makeTrack($owner);

        $this->actingAs($owner);
        (new AddRelatedTrack)->add($owner, $host, $related);

        $this->actingAs($stranger);

        $this->expectException(AuthorizationException::class);

        try {
            (new RemoveRelatedTrack)->remove($stranger, $host, $related);
        } finally {
            // Two rows: the relation between two tracks of the SAME
            // persona goes both ways.
            $this->assertDatabaseCount('related_tracks', 2);
        }
    }

    public function test_deleting_a_track_removes_its_relations(): void
    {
        // The cascade on the foreign keys: a related track of a
        // deleted track must not outlive it.
        $owner = User::factory()->create();
        $host = $this->makeTrack($owner);
        $related = $this->makeTrack($owner);

        $this->actingAs($owner);
        (new AddRelatedTrack)->add($owner, $host, $related);

        $host->delete();

        $this->assertDatabaseCount('related_tracks', 0);
    }

    /**
     * A track owned by the account.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function makeTrack(User $user, string $title = 'A track', array $overrides = []): Track
    {
        return Track::factory()
            ->for(PersonaTest::personaOf($user))
            ->create(array_merge(['title' => $title], $overrides));
    }
}
