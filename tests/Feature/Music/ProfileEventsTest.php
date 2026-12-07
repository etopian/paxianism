<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Profiles\Show;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The "Events" tab of a profile and the "Add event" modal that
 * fills it.
 */
class ProfileEventsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_tab_is_in_the_profile_tab_bar(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        $html = (string) $this->get('/p/'.PersonaTest::personaOf($user)->slug)->assertOk()->getContent();

        $this->assertStringContainsString(
            'href="'.url('/p/'.PersonaTest::personaOf($user)->slug.'/events').'"',
            $html,
        );
    }

    public function test_the_tab_lists_the_public_events(): void
    {
        $user = User::factory()->create(['username' => 'artist']);
        $event = Event::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'Midnight Drive Tour',
            'venue' => 'Koko',
            'city' => 'London',
        ]);

        $html = (string) $this->get('/p/'.PersonaTest::personaOf($user)->slug.'/events')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Midnight Drive Tour', $html);
        $this->assertStringContainsString('Koko, London', $html);
        $this->assertStringContainsString('data-test="profile-event-row"', $html);
    }

    public function test_a_private_event_is_not_listed(): void
    {
        $user = User::factory()->create(['username' => 'artist']);
        Event::factory()->for(PersonaTest::personaOf($user))->private()->create(['title' => 'Secret rehearsal']);

        $html = (string) $this->get('/p/'.PersonaTest::personaOf($user)->slug.'/events')
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('Secret rehearsal', $html);
    }

    public function test_the_upcoming_events_come_before_the_past_ones(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        Event::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'Later show',
            'starts_at' => now()->addMonth(),
        ]);
        Event::factory()->for(PersonaTest::personaOf($user))->past()->create([
            'title' => 'Earlier show',
            'starts_at' => now()->subMonth(),
        ]);

        $html = (string) $this->get('/p/'.PersonaTest::personaOf($user)->slug.'/events')
            ->assertOk()
            ->getContent();

        $this->assertLessThan(
            strpos($html, 'Earlier show'),
            strpos($html, 'Later show'),
            'The upcoming event must be listed before the past one.',
        );
    }

    public function test_the_owner_can_announce_an_event(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        Livewire::actingAs($user)
            ->test(Show::class, ['persona' => PersonaTest::personaOf($user)])
            ->call('openEventModal')
            ->assertSet('showEventModal', true)
            ->set('eventTitle', 'Midnight Drive Tour')
            ->set('eventVenue', 'Koko')
            ->set('eventCity', 'London')
            ->set('eventStartsAt', now()->addWeek()->format('Y-m-d\TH:i'))
            ->set('eventTicketUrl', 'https://tickets.example.com/night')
            ->call('saveEvent')
            ->assertHasNoErrors()
            ->assertSet('showEventModal', false);

        $this->assertDatabaseHas('events', [
            'persona_id' => PersonaTest::personaOf($user)->id,
            'title' => 'Midnight Drive Tour',
            'venue' => 'Koko',
            'city' => 'London',
            'is_public' => true,
        ]);
    }

    public function test_the_event_belongs_to_the_signed_in_user(): void
    {
        $user = User::factory()->create(['username' => 'artist']);
        $other = User::factory()->create(['username' => 'someone-else']);

        Livewire::actingAs($other)
            ->test(Show::class, ['persona' => PersonaTest::personaOf($user)])
            ->call('openEventModal')
            ->assertSet('showEventModal', false)
            ->set('eventTitle', 'Not mine')
            ->set('eventStartsAt', now()->addWeek()->format('Y-m-d\TH:i'))
            ->call('saveEvent')
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('events', ['title' => 'Not mine']);
    }

    public function test_the_event_needs_a_title_and_a_date(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        Livewire::actingAs($user)
            ->test(Show::class, ['persona' => PersonaTest::personaOf($user)])
            ->call('saveEvent')
            ->assertHasErrors(['eventTitle' => 'required', 'eventStartsAt' => 'required']);

        $this->assertDatabaseCount('events', 0);
    }

    public function test_the_event_cannot_end_before_it_starts(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        Livewire::actingAs($user)
            ->test(Show::class, ['persona' => PersonaTest::personaOf($user)])
            ->set('eventTitle', 'Backwards')
            ->set('eventStartsAt', now()->addWeek()->format('Y-m-d\TH:i'))
            ->set('eventEndsAt', now()->addDay()->format('Y-m-d\TH:i'))
            ->call('saveEvent')
            ->assertHasErrors(['eventEndsAt']);

        $this->assertDatabaseCount('events', 0);
    }

    public function test_the_add_event_button_is_rendered_for_the_owner(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        $html = (string) $this->actingAs($user)
            ->get('/p/'.PersonaTest::personaOf($user)->slug)
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-test="profile-add-event-button"', $html);
    }

    public function test_the_owner_can_edit_an_event(): void
    {
        $user = User::factory()->create(['username' => 'artist']);
        $event = Event::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'Midnight Drive Tour',
            'venue' => 'Koko',
        ]);

        Livewire::actingAs($user)
            ->test(Show::class, ['persona' => PersonaTest::personaOf($user)])
            ->call('openEditEventModal', $event->id)
            ->assertSet('showEventModal', true)
            ->assertSet('editingEventId', $event->id)
            ->assertSet('eventTitle', 'Midnight Drive Tour')
            ->assertSet('eventVenue', 'Koko')
            ->set('eventTitle', 'Midnight Drive Tour II')
            ->set('eventVenue', 'Brixton Academy')
            ->call('saveEvent')
            ->assertHasNoErrors()
            ->assertSet('showEventModal', false)
            ->assertSet('editingEventId', null);

        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'title' => 'Midnight Drive Tour II',
            'venue' => 'Brixton Academy',
        ]);
    }

    public function test_the_edit_button_is_only_rendered_for_the_owner(): void
    {
        $user = User::factory()->create(['username' => 'artist']);
        Event::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Midnight Drive Tour']);

        $ownerHtml = (string) $this->actingAs($user)
            ->get('/p/'.PersonaTest::personaOf($user)->slug.'/events')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-test="profile-event-edit"', $ownerHtml);
    }

    public function test_a_guest_cannot_edit_an_event(): void
    {
        $user = User::factory()->create(['username' => 'artist']);
        $event = Event::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Midnight Drive Tour']);

        Livewire::test(Show::class, ['persona' => PersonaTest::personaOf($user)])
            ->call('openEditEventModal', $event->id)
            ->assertSet('showEventModal', false)
            ->set('eventTitle', 'Hijacked')
            ->set('eventStartsAt', now()->addWeek()->format('Y-m-d\TH:i'))
            ->call('saveEvent')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('events', ['id' => $event->id, 'title' => 'Midnight Drive Tour']);
    }

    public function test_an_event_of_somebody_else_cannot_be_edited(): void
    {
        $user = User::factory()->create(['username' => 'artist']);
        $other = User::factory()->create(['username' => 'someone-else']);
        $event = Event::factory()->for(PersonaTest::personaOf($other))->create(['title' => 'Somebody else event']);

        Livewire::actingAs($user)
            ->test(Show::class, ['persona' => PersonaTest::personaOf($user)])
            ->call('openEditEventModal', $event->id)
            ->assertSet('showEventModal', false)
            ->set('eventTitle', 'Hijacked')
            ->set('eventStartsAt', now()->addWeek()->format('Y-m-d\TH:i'))
            ->call('saveEvent')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('events', ['id' => $event->id, 'title' => 'Somebody else event']);
    }

    public function test_the_add_event_button_sits_above_the_event_list(): void
    {
        $user = User::factory()->create(['username' => 'artist']);
        Event::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Midnight Drive Tour']);

        $html = (string) $this->actingAs($user)
            ->get('/p/'.PersonaTest::personaOf($user)->slug.'/events')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-test="profile-events-add-button"', $html);

        // The button is ABOVE the list, not below it.
        $this->assertLessThan(
            strpos($html, 'data-test="profile-event-row"'),
            strpos($html, 'data-test="profile-events-add-button"'),
        );
    }

    public function test_the_empty_state_offers_a_real_button(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        $html = (string) $this->actingAs($user)
            ->get('/p/'.PersonaTest::personaOf($user)->slug.'/events')
            ->assertOk()
            ->getContent();

        // The empty state carries a <button> (not a text link) that
        // opens the same modal.
        $this->assertMatchesRegularExpression(
            '/<button[^>]*data-test="profile-events-empty-add"[^>]*>/',
            $html,
        );
    }

    public function test_the_add_event_button_is_not_rendered_for_a_guest(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        $html = (string) $this->get('/p/'.PersonaTest::personaOf($user)->slug)
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('data-test="profile-add-event-button"', $html);
    }

    public function test_a_guest_cannot_announce_an_event(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        Livewire::test(Show::class, ['persona' => PersonaTest::personaOf($user)])
            ->call('openEventModal')
            ->assertSet('showEventModal', false)
            ->set('eventTitle', 'Nope')
            ->set('eventStartsAt', now()->addWeek()->format('Y-m-d\TH:i'))
            ->call('saveEvent')
            ->assertHasNoErrors();

        $this->assertDatabaseCount('events', 0);
    }

    public function test_the_modal_panel_grows_instead_of_scrolling_its_contents(): void
    {
        // The form is taller than a laptop screen. A native
        // <dialog> caps itself at the height of the viewport, so
        // the fields would scroll INSIDE the panel. The modal
        // scrolls the OVERLAY instead (`scroll="body"`), which
        // leaves the panel as tall as its content.
        $user = User::factory()->create(['username' => 'artist']);

        $html = (string) $this->actingAs($user)
            ->get('/p/'.PersonaTest::personaOf($user)->slug.'/events')
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression(
            '/data-test="profile-event-modal".*?<dialog[^>]*data-flux-modal-overflow/s',
            $html,
            'The event modal must scroll the overlay, not the panel.',
        );
    }
}
