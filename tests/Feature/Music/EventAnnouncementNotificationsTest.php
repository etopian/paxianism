<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Models\Event;
use App\Models\Follow;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The notification the followers get when an event is announced.
 *
 * Followers follow PERSONAS, so the notification lands in the bell
 * of the accounts behind the personas that follow the announcer.
 * The artist never hears about their own event, and a private
 * event (a reminder for its owner) notifies nobody.
 */
class EventAnnouncementNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_announcing_an_event_notifies_the_followers(): void
    {
        $artist = User::factory()->create();
        $fan = User::factory()->create();

        Follow::create([
            'follower_persona_id' => PersonaTest::personaOf($fan)->id,
            'followed_persona_id' => PersonaTest::personaOf($artist)->id,
        ]);

        Event::factory()->for(PersonaTest::personaOf($artist))->create([
            'title' => 'Midnight Drive Tour',
        ]);

        $this->assertSame(1, $fan->notifications()->count());

        $notification = $fan->notifications()->first();

        $this->assertSame('event_announced', $notification->data['type']);
        $this->assertSame('Midnight Drive Tour', $notification->data['event_title']);
        $this->assertSame(PersonaTest::personaOf($artist)->slug, $notification->data['actor_slug']);
    }

    public function test_the_artist_is_not_notified_of_their_own_event(): void
    {
        $artist = User::factory()->create();
        $fan = User::factory()->create();

        Follow::create([
            'follower_persona_id' => PersonaTest::personaOf($fan)->id,
            'followed_persona_id' => PersonaTest::personaOf($artist)->id,
        ]);

        Event::factory()->for(PersonaTest::personaOf($artist))->create();

        // The artist only has the "somebody followed you" notice.
        $this->assertSame(1, $artist->notifications()->count());
        $this->assertSame('persona_followed', $artist->notifications()->first()->data['type']);
    }

    public function test_a_private_event_notifies_nobody(): void
    {
        $artist = User::factory()->create();
        $fan = User::factory()->create();

        Follow::create([
            'follower_persona_id' => PersonaTest::personaOf($fan)->id,
            'followed_persona_id' => PersonaTest::personaOf($artist)->id,
        ]);

        Event::factory()->for(PersonaTest::personaOf($artist))->private()->create();

        $this->assertSame(0, $fan->notifications()->count());
    }

    public function test_a_stranger_is_not_notified(): void
    {
        $artist = User::factory()->create();
        $stranger = User::factory()->create();

        Event::factory()->for(PersonaTest::personaOf($artist))->create();

        $this->assertSame(0, $stranger->notifications()->count());
    }

    public function test_the_notification_names_the_event(): void
    {
        $artist = User::factory()->create();
        $fan = User::factory()->create();

        Follow::create([
            'follower_persona_id' => PersonaTest::personaOf($fan)->id,
            'followed_persona_id' => PersonaTest::personaOf($artist)->id,
        ]);

        Event::factory()->for(PersonaTest::personaOf($artist))->create([
            'title' => 'Midnight Drive Tour',
        ]);

        $html = (string) $this->actingAs($fan)
            ->get(route('notifications.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('announced the event', $html);
        $this->assertStringContainsString('Midnight Drive Tour', $html);
    }
}
