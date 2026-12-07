<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Actions\CreateEvent;
use App\Livewire\Profiles\Show;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The extra links of an event.
 *
 * An event carries the tickets in their own field and any number of
 * extra links (the venue's page, the band's page, a video) in the
 * `links` column. The artist adds them with the "+" button of the
 * event modal.
 */
class EventLinksTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_plus_button_adds_a_link_row(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        Livewire::actingAs($user)
            ->test(Show::class, ['persona' => PersonaTest::personaOf($user)])
            ->call('openEventModal')
            ->assertSet('eventLinks', [])
            ->call('addEventLink')
            ->assertCount('eventLinks', 1)
            ->call('addEventLink')
            ->assertCount('eventLinks', 2);
    }

    public function test_the_owner_can_save_several_links(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        Livewire::actingAs($user)
            ->test(Show::class, ['persona' => PersonaTest::personaOf($user)])
            ->call('openEventModal')
            ->call('addEventLink')
            ->call('addEventLink')
            ->set('eventTitle', 'Midnight Drive Tour')
            ->set('eventStartsAt', now()->addWeek()->format('Y-m-d\TH:i'))
            ->set('eventLinks.0.label', 'The venue')
            ->set('eventLinks.0.url', 'https://koko.example.com')
            ->set('eventLinks.1.label', 'The band')
            ->set('eventLinks.1.url', 'https://band.example.com')
            ->call('saveEvent')
            ->assertHasNoErrors();

        $event = Event::query()->firstOrFail();

        $this->assertSame([
            ['label' => 'The venue', 'url' => 'https://koko.example.com'],
            ['label' => 'The band', 'url' => 'https://band.example.com'],
        ], $event->links);
    }

    public function test_a_link_row_without_a_url_is_dropped(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        Livewire::actingAs($user)
            ->test(Show::class, ['persona' => PersonaTest::personaOf($user)])
            ->call('openEventModal')
            ->call('addEventLink')
            ->set('eventTitle', 'Midnight Drive Tour')
            ->set('eventStartsAt', now()->addWeek()->format('Y-m-d\TH:i'))
            ->set('eventLinks.0.label', 'A row the artist left alone')
            ->call('saveEvent')
            ->assertHasNoErrors();

        $event = Event::query()->firstOrFail();

        $this->assertNull($event->links);
    }

    public function test_a_link_row_without_a_url_is_not_an_error(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        Livewire::actingAs($user)
            ->test(Show::class, ['persona' => PersonaTest::personaOf($user)])
            ->call('openEventModal')
            ->call('addEventLink')
            ->set('eventTitle', 'Midnight Drive Tour')
            ->set('eventStartsAt', now()->addWeek()->format('Y-m-d\TH:i'))
            ->call('saveEvent')
            ->assertHasNoErrors();

        $this->assertDatabaseCount('events', 1);
    }

    public function test_a_link_has_to_be_an_http_address(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        Livewire::actingAs($user)
            ->test(Show::class, ['persona' => PersonaTest::personaOf($user)])
            ->call('openEventModal')
            ->call('addEventLink')
            ->set('eventTitle', 'Midnight Drive Tour')
            ->set('eventStartsAt', now()->addWeek()->format('Y-m-d\TH:i'))
            ->set('eventLinks.0.url', 'javascript:alert(1)')
            ->call('saveEvent')
            ->assertHasErrors(['eventLinks.0.url']);

        $this->assertDatabaseCount('events', 0);
    }

    public function test_the_action_refuses_a_link_that_is_not_an_address(): void
    {
        $persona = PersonaTest::personaOf(User::factory()->create());

        $this->expectException(ValidationException::class);

        (new CreateEvent)->create([
            'title' => 'Midnight Drive Tour',
            'starts_at' => now()->addWeek()->format('Y-m-d\TH:i'),
            'links' => [
                ['label' => 'Bad', 'url' => 'javascript:alert(1)'],
            ],
        ], $persona);
    }

    public function test_the_modal_carries_the_add_link_button(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        $html = (string) $this->actingAs($user)
            ->get('/p/'.PersonaTest::personaOf($user)->slug)
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-test="profile-event-link-add"', $html);
    }

    public function test_the_links_are_shown_on_the_event_row(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        Event::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'Midnight Drive Tour',
            'links' => [
                ['label' => 'The venue', 'url' => 'https://koko.example.com'],
            ],
        ]);

        $html = (string) $this->get('/p/'.PersonaTest::personaOf($user)->slug.'/events')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-test="profile-event-link"', $html);
        $this->assertStringContainsString('https://koko.example.com', $html);
        $this->assertStringContainsString('The venue', $html);
    }

    public function test_the_links_are_pre_filled_when_the_event_is_edited(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        $event = Event::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'Midnight Drive Tour',
            'links' => [
                ['label' => 'The venue', 'url' => 'https://koko.example.com'],
            ],
        ]);

        Livewire::actingAs($user)
            ->test(Show::class, ['persona' => PersonaTest::personaOf($user)])
            ->call('openEditEventModal', $event->id)
            ->assertCount('eventLinks', 1)
            ->assertSet('eventLinks.0.label', 'The venue')
            ->assertSet('eventLinks.0.url', 'https://koko.example.com');
    }

    public function test_a_link_can_be_removed(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        Livewire::actingAs($user)
            ->test(Show::class, ['persona' => PersonaTest::personaOf($user)])
            ->call('openEventModal')
            ->call('addEventLink')
            ->call('addEventLink')
            ->assertCount('eventLinks', 2)
            ->call('removeEventLink', 0)
            ->assertCount('eventLinks', 1)
            ->assertSet('eventLinks.0.label', '');
    }

    public function test_a_stranger_cannot_add_a_link(): void
    {
        $user = User::factory()->create(['username' => 'artist']);
        $other = User::factory()->create(['username' => 'someone-else']);

        Livewire::actingAs($other)
            ->test(Show::class, ['persona' => PersonaTest::personaOf($user)])
            ->call('openEventModal')
            ->assertSet('showEventModal', false)
            ->call('addEventLink')
            ->assertCount('eventLinks', 0);
    }

    public function test_the_links_are_capped(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        $component = Livewire::actingAs($user)
            ->test(Show::class, ['persona' => PersonaTest::personaOf($user)]);

        for ($i = 0; $i < Event::MAX_LINKS + 5; $i++) {
            $component->call('addEventLink');
        }

        $component->assertCount('eventLinks', Event::MAX_LINKS);
    }

    public function test_the_model_lists_the_links_of_an_event(): void
    {
        $event = new Event([
            'ticket_url' => 'https://tickets.example.com',
            'links' => [
                ['label' => 'The venue', 'url' => 'https://koko.example.com'],
                ['label' => '', 'url' => 'https://band.example.com'],
            ],
        ]);

        $this->assertSame([
            ['label' => 'Tickets', 'url' => 'https://tickets.example.com'],
            ['label' => 'The venue', 'url' => 'https://koko.example.com'],
            ['label' => 'Link', 'url' => 'https://band.example.com'],
        ], $event->linkRows());
    }
}
