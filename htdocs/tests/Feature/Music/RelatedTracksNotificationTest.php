<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Actions\AddRelatedTrack;
use App\Livewire\Actions\RemoveRelatedTrack;
use App\Models\Track;
use App\Models\User;
use App\Notifications\TrackRelated;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The RELATED TRACKS around the artist: the notification for the
 * other artist and the two-way rule inside one catalogue.
 *
 * The relation belongs to the artist of the HOST track -- their
 * sidebar carries the block -- but the artist of the RELATED track
 * is told that their track now sits on somebody else's page.
 *
 * Inside ONE artist's catalogue the relation goes both ways: the
 * two tracks belong to the same persona, so each of them lists the
 * other.
 */
class RelatedTracksNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_other_artist_is_told_that_their_track_was_related(): void
    {
        $artist = User::factory()->create();
        $other = User::factory()->create();

        $host = $this->makeTrack($artist, 'Host track');
        $related = $this->makeTrack($other, 'Related track');

        $this->actingAs($artist);

        $this->assertTrue((new AddRelatedTrack)->add($artist, $host, $related));

        // The OTHER artist is told.
        $this->assertCount(1, $other->notifications);

        $notification = $other->notifications()->firstOrFail();
        $this->assertSame('track_related', $notification->data['type']);
        $this->assertSame($related->id, $notification->data['track_id']);
        $this->assertSame($related->title, $notification->data['track_title']);
        $this->assertSame($host->title, $notification->data['host_track_title']);
        $this->assertSame(
            PersonaTest::personaOf($artist)->slug,
            $notification->data['actor_slug'],
        );
    }

    public function test_the_actor_is_not_told_about_their_own_action(): void
    {
        $artist = User::factory()->create();
        $other = User::factory()->create();

        $host = $this->makeTrack($artist, 'Host track');
        $related = $this->makeTrack($other, 'Related track');

        $this->actingAs($artist);

        (new AddRelatedTrack)->add($artist, $host, $related);

        $this->assertCount(0, $artist->notifications);
    }

    public function test_the_notification_names_the_actor_and_both_tracks(): void
    {
        $artist = User::factory()->create(['name' => 'Ali Hassan']);
        $other = User::factory()->create();

        $host = $this->makeTrack($artist, 'Midnight Drive');
        $related = $this->makeTrack($other, 'Echoes');

        $this->actingAs($artist);
        (new AddRelatedTrack)->add($artist, $host, $related);

        $this->actingAs($other);

        $response = $this->get(route('notifications.index'));
        $response->assertOk();
        $response->assertSee('Ali Hassan');
        $response->assertSee('Midnight Drive');
        $response->assertSee('Echoes');
    }

    public function test_two_tracks_of_the_same_artist_are_related_both_ways(): void
    {
        $artist = User::factory()->create();

        $host = $this->makeTrack($artist, 'Host track');
        $related = $this->makeTrack($artist, 'Related track');

        $this->actingAs($artist);

        $this->assertTrue((new AddRelatedTrack)->add($artist, $host, $related));

        // The host lists the related track ...
        $this->assertDatabaseHas('related_tracks', [
            'track_id' => $host->id,
            'related_track_id' => $related->id,
        ]);

        // ... and the related track lists the host.
        $this->assertDatabaseHas('related_tracks', [
            'track_id' => $related->id,
            'related_track_id' => $host->id,
        ]);

        $this->assertSame(
            [$related->id],
            $host->relatedTracks()->pluck('tracks.id')->map(fn ($id): int => (int) $id)->all(),
        );
        $this->assertSame(
            [$host->id],
            $related->relatedTracks()->pluck('tracks.id')->map(fn ($id): int => (int) $id)->all(),
        );
    }

    public function test_a_relation_inside_the_own_catalogue_notifies_nobody(): void
    {
        $artist = User::factory()->create();

        $host = $this->makeTrack($artist, 'Host track');
        $related = $this->makeTrack($artist, 'Related track');

        $this->actingAs($artist);

        (new AddRelatedTrack)->add($artist, $host, $related);

        $this->assertCount(0, $artist->notifications);
    }

    public function test_detaching_a_relation_inside_the_own_catalogue_removes_both_ways(): void
    {
        $artist = User::factory()->create();

        $host = $this->makeTrack($artist, 'Host track');
        $related = $this->makeTrack($artist, 'Related track');

        $this->actingAs($artist);

        (new AddRelatedTrack)->add($artist, $host, $related);
        $this->assertDatabaseCount('related_tracks', 2);

        $this->assertTrue((new RemoveRelatedTrack)->remove($artist, $host, $related));
        $this->assertDatabaseCount('related_tracks', 0);
    }

    public function test_a_relation_between_two_artists_is_not_mirrored(): void
    {
        $artist = User::factory()->create();
        $other = User::factory()->create();

        $host = $this->makeTrack($artist, 'Host track');
        $related = $this->makeTrack($other, 'Related track');

        $this->actingAs($artist);

        (new AddRelatedTrack)->add($artist, $host, $related);

        // One row: the OTHER artist decides what their own sidebar
        // shows.
        $this->assertDatabaseCount('related_tracks', 1);
        $this->assertSame(
            [$host->id],
            $related->relatedTo()->pluck('tracks.id')->map(fn ($id): int => (int) $id)->all(),
        );
    }

    public function test_the_notification_carries_the_related_tracks_title(): void
    {
        $artist = User::factory()->create();
        $other = User::factory()->create();

        $host = $this->makeTrack($artist, 'Host track');
        $related = $this->makeTrack($other, 'Related track');

        $this->actingAs($artist);
        (new AddRelatedTrack)->add($artist, $host, $related);

        $notification = $other->notifications()->firstOrFail();

        $this->assertSame(TrackRelated::class, $notification->type);
        $this->assertSame(
            (new TrackRelated(
                PersonaTest::personaOf($artist),
                $host,
                $related,
                PersonaTest::personaOf($other),
            ))->toDatabase($other)->data,
            $notification->data,
        );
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
