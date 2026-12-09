<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Livewire\Services\Editor;
use App\Models\Persona;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The data layer and the editor of the
 * SERVICE content type: what a persona
 * OFFERS (mixing, mastering, session
 * playing, artwork).
 *
 * These tests pin the model contracts:
 * the persona relation, the slug
 * generation (from the title, with
 * numeric suffixes on collision), the
 * SANITIZATION of the rich-text body
 * (`App\Support\HtmlSanitizer` runs on
 * every save -- the Tiptap editor is a
 * UI, not a security boundary), the
 * derived `body_text`, the excerpts,
 * and the editor component (auth,
 * ownership, the acting persona as the
 * author, the image upload flow).
 */
class ServiceTest extends TestCase
{
    use RefreshDatabase;

    private function makeService(User $user, array $overrides = []): Service
    {
        return Service::factory()->for(PersonaTest::personaOf($user))->create($overrides);
    }

    // -----------------------------------------------------------------
    // The data layer
    // -----------------------------------------------------------------

    public function test_service_belongs_to_a_persona(): void
    {
        $user = User::factory()->create();
        $service = $this->makeService($user);

        $this->assertSame(
            PersonaTest::personaOf($user)->id,
            $service->persona->id,
        );
    }

    public function test_saving_a_service_generates_a_slug_from_the_title(): void
    {
        $user = User::factory()->create();

        $service = new Service;
        $service->persona_id = PersonaTest::personaOf($user)->id;
        $service->title = 'Mixing & Mastering Deluxe';
        $service->save();

        $this->assertSame('mixing-mastering-deluxe', $service->slug);
    }

    public function test_slug_collisions_get_a_numeric_suffix(): void
    {
        $user = User::factory()->create();
        // The slug is given explicitly so it matches the overridden
        // title (the factory pre-computes its slug from its own
        // random title).
        $first = $this->makeService($user, ['title' => 'Session Guitar', 'slug' => 'session-guitar']);

        $second = new Service;
        $second->persona_id = PersonaTest::personaOf($user)->id;
        $second->title = 'Session Guitar';
        $second->save();

        $this->assertSame('session-guitar', $first->slug);
        $this->assertSame('session-guitar-1', $second->slug);
    }

    public function test_saving_a_service_sanitizes_the_body_html(): void
    {
        $user = User::factory()->create();

        $service = new Service;
        $service->persona_id = PersonaTest::personaOf($user)->id;
        $service->title = 'A dirty body';
        $service->body_html = '<p>Hello <strong>world</strong></p>'
            .'<script>alert(1)</script>'
            .'<img src="/storage/a.png" onerror="x()" alt="pic">'
            .'<a href="javascript:alert(1)">bad</a>';
        $service->save();

        $html = (string) $service->body_html;

        $this->assertStringContainsString('<strong>world</strong>', $html);
        $this->assertStringNotContainsString('script', $html);
        $this->assertStringNotContainsString('onerror', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringContainsString('src="/storage/a.png"', $html);
        // The refused link is unwrapped into its text.
        $this->assertStringContainsString('bad', $html);
    }

    public function test_the_image_plus_alignment_attribute_survives_the_sanitizer(): void
    {
        // `tiptap-image-plus` serializes the alignment of an image
        // as an `alignment` ATTRIBUTE on the `<img>` (left / center
        // / right); the sanitizer must keep it, so the round trip
        // through a save -- and the read view's `img[alignment]`
        // styling -- hold.
        $user = User::factory()->create();

        $service = new Service;
        $service->persona_id = PersonaTest::personaOf($user)->id;
        $service->title = 'An aligned image';
        $service->body_html = '<p><img src="/storage/a.png" alt="pic" alignment="left" width="45%"></p>';
        $service->save();

        $html = (string) $service->body_html;

        $this->assertStringContainsString('alignment="left"', $html);
        $this->assertStringContainsString('src="/storage/a.png"', $html);
    }

    public function test_saving_a_service_derives_the_body_text(): void
    {
        $user = User::factory()->create();

        $service = new Service;
        $service->persona_id = PersonaTest::personaOf($user)->id;
        $service->title = 'A plain body';
        $service->body_html = '<h2>What you get</h2><p>Mixed in <em>48 hours</em>.</p>';
        $service->save();

        $this->assertSame('What you get Mixed in 48 hours.', $service->body_text);
    }

    public function test_excerpt_prefers_the_summary_over_the_body(): void
    {
        $service = $this->makeService(User::factory()->create(), [
            'summary' => 'A short pitch.',
            'body_html' => '<p>A much longer body that nobody should see in the card.</p>',
        ]);

        $this->assertSame('A short pitch.', $service->excerpt());
    }

    public function test_excerpt_falls_back_to_the_body_and_truncates(): void
    {
        $paragraph = str_repeat('word ', 60);
        $service = $this->makeService(User::factory()->create(), [
            'summary' => null,
            'body_html' => '<p>'.$paragraph.'</p>',
        ]);

        $excerpt = $service->excerpt(40);

        $this->assertTrue(mb_strlen($excerpt) <= 45);
        $this->assertStringEndsWith('…', $excerpt);
    }

    // -----------------------------------------------------------------
    // The editor
    // -----------------------------------------------------------------

    public function test_the_editor_requires_authentication(): void
    {
        $this->get(route('services.create'))->assertRedirect('login');
    }

    public function test_the_editor_403s_for_a_stranger_on_edit(): void
    {
        $author = User::factory()->create();
        $service = $this->makeService($author);

        $stranger = User::factory()->create();

        $response = $this->actingAs($stranger)
            ->get(route('services.edit', ['service' => $service->slug]));

        $response->assertForbidden();
    }

    public function test_the_editor_is_reachable_for_a_manager_on_edit(): void
    {
        $author = User::factory()->create();
        $service = $this->makeService($author);

        $response = $this->actingAs($author)
            ->get(route('services.edit', ['service' => $service->slug]));

        $response->assertOk();
    }

    public function test_creating_a_service_authors_it_as_the_acting_persona(): void
    {
        $user = User::factory()->create();
        $persona = PersonaTest::personaOf($user);

        $this->actingAs($user);
        PersonaTest::actAs($user, $persona);

        Livewire::test(Editor::class)
            ->set('title', 'Mixing & Mastering')
            ->set('summary', 'Radio-ready mixes.')
            ->set('bodyHtml', '<p>Two revisions included.</p>')
            ->set('isPublic', true)
            ->call('save')
            ->assertRedirect(route('services.show', [
                'persona' => $persona->slug,
                'service' => 'mixing-mastering',
            ]));

        $service = Service::query()->where('slug', 'mixing-mastering')->firstOrFail();

        $this->assertSame($persona->id, $service->persona_id);
        $this->assertSame('Radio-ready mixes.', $service->summary);
        $this->assertStringContainsString('Two revisions included.', (string) $service->body_html);
        $this->assertTrue($service->is_public);
    }

    public function test_a_private_service_is_stored_as_a_draft(): void
    {
        $user = User::factory()->create();
        $persona = PersonaTest::personaOf($user);

        $this->actingAs($user);
        PersonaTest::actAs($user, $persona);

        Livewire::test(Editor::class)
            ->set('title', 'Secret offering')
            ->set('isPublic', false)
            ->call('save');

        $service = Service::query()->where('title', 'Secret offering')->firstOrFail();

        $this->assertFalse($service->is_public);
    }

    public function test_saving_a_service_stores_a_trimmed_location(): void
    {
        $user = User::factory()->create();
        $persona = PersonaTest::personaOf($user);

        $this->actingAs($user);
        PersonaTest::actAs($user, $persona);

        Livewire::test(Editor::class)
            ->set('title', 'Located offering')
            ->set('location', '  Berlin  ')
            ->call('save');

        $service = Service::query()->where('title', 'Located offering')->firstOrFail();
        $this->assertSame('Berlin', $service->location);

        // A blank location is stored as NULL.
        Livewire::test(Editor::class)
            ->set('title', 'Unlocated offering')
            ->set('location', '   ')
            ->call('save');

        $service = Service::query()->where('title', 'Unlocated offering')->firstOrFail();
        $this->assertNull($service->location);
    }

    public function test_the_search_payload_includes_the_location(): void
    {
        $user = User::factory()->create();
        $service = $this->makeService($user, ['location' => 'Berlin']);

        $this->assertSame('Berlin', $service->toSearchableArray()['location']);
    }

    public function test_the_editor_validates_a_missing_title(): void
    {
        $user = User::factory()->create();
        $persona = PersonaTest::personaOf($user);

        $this->actingAs($user);
        PersonaTest::actAs($user, $persona);

        Livewire::test(Editor::class)
            ->set('title', '')
            ->call('save')
            ->assertHasErrors(['title' => 'required']);

        $this->assertSame(0, Service::query()->count());
    }

    public function test_an_image_upload_lands_in_the_personas_media_library(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $persona = PersonaTest::personaOf($user);

        $this->actingAs($user);
        PersonaTest::actAs($user, $persona);

        $component = Livewire::test(Editor::class);

        $component->set('mediaFile', UploadedFile::fake()->image('wave.png', 100, 100));

        // The media row belongs to the ACTING persona, in the
        // persona's media collection.
        $media = $persona->getMedia(Persona::MEDIA_COLLECTION);

        $this->assertCount(1, $media);
        $this->assertSame($persona->id, (int) $media->first()->model_id);
        $this->assertSame(Persona::class, $media->first()->model_type);

        // The file lives on the public disk, where the browser
        // can read it.
        $url = $media->first()->getUrl();
        $this->assertNotSame('', $url);
        $path = str_replace(Storage::disk('public')->url(''), '', $url);
        Storage::disk('public')->assertExists($path);

        // The scoped lookup hands out the URL.
        $this->assertSame($url, $component->instance()->mediaUrlFor((int) $media->first()->id));

        // And the grid shows the row.
        $items = $component->instance()->mediaItems;
        $this->assertCount(1, $items);
        $this->assertSame((int) $media->first()->id, $items[0]['id']);
    }

    public function test_an_image_upload_refuses_a_non_image(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $persona = PersonaTest::personaOf($user);

        $this->actingAs($user);
        PersonaTest::actAs($user, $persona);

        $component = Livewire::test(Editor::class);

        $component->set('mediaFile', UploadedFile::fake()->create('evil.txt', 10))
            ->assertHasErrors(['mediaFile']);

        // The refused file is dropped from the property, so the
        // hook does not re-run, and NOTHING was added to the
        // library.
        $this->assertNull($component->instance()->mediaFile);
        $this->assertCount(0, $persona->getMedia(Persona::MEDIA_COLLECTION));
    }

    public function test_the_media_url_lookup_refuses_another_personas_media(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $persona = PersonaTest::personaOf($user);
        $stranger = User::factory()->create();
        $strangerPersona = PersonaTest::personaOf($stranger);

        // Hold the fake file in a variable: the temp file behind
        // `fake()->image()` is deleted the moment the object is
        // garbage-collected, so chaining `->getRealPath()` into
        // the call would hand spatie a path to a dead file.
        $fake = UploadedFile::fake()->image('theirs.png', 10, 10);
        $strangerMedia = $strangerPersona
            ->addMedia($fake->getRealPath())
            ->toMediaCollection(Persona::MEDIA_COLLECTION);

        $this->actingAs($user);
        PersonaTest::actAs($user, $persona);

        // A hand-crafted Livewire call with a FOREIGN media id:
        // the scoped lookup answers null and nothing is handed
        // out.
        $component = Livewire::test(Editor::class);

        $this->assertNull($component->instance()->mediaUrlFor((int) $strangerMedia->id));

        // Deleting through the same call is a silent no-op too:
        // the stranger's row survives.
        $component->instance()->deleteMedia((int) $strangerMedia->id);
        $this->assertNotNull($strangerMedia->fresh());
    }

    public function test_media_can_be_deleted_from_the_library(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $persona = PersonaTest::personaOf($user);

        $this->actingAs($user);
        PersonaTest::actAs($user, $persona);

        // Hold the fake file in a variable (see the note in the
        // stranger test above).
        $fake = UploadedFile::fake()->image('wave.png', 10, 10);
        $media = $persona
            ->addMedia($fake->getRealPath())
            ->toMediaCollection(Persona::MEDIA_COLLECTION);

        $path = str_replace(Storage::disk('public')->url(''), '', $media->getUrl());

        $component = Livewire::test(Editor::class);
        $component->instance()->deleteMedia((int) $media->id);

        // The row AND the file are gone.
        $this->assertNull($media->fresh());
        Storage::disk('public')->assertMissing($path);

        // A FRESH component re-renders the grid empty (the old
        // instance's computed `mediaItems` is memoized from its
        // first render -- in the real app the delete action is
        // followed by a re-render, which is what this mirrors).
        $fresh = Livewire::test(Editor::class);
        $this->assertCount(0, $fresh->instance()->mediaItems);
    }

    public function test_the_media_modal_is_part_of_the_editor(): void
    {
        $user = User::factory()->create();
        $persona = PersonaTest::personaOf($user);

        $this->actingAs($user);
        PersonaTest::actAs($user, $persona);

        Livewire::test(Editor::class)
            ->assertSee('data-test="service-media-modal"', false)
            ->assertSee('data-test="service-media-dropzone"', false)
            ->assertSee('data-test="service-media-upload-input"', false)
            ->assertSee('data-test="service-media-empty"', false)
            ->assertSee('data-test="service-media-insert"', false)
            ->set('showMedia', true)
            ->assertSee('data-test="service-media-grid"', false);
    }

    public function test_a_media_upload_requires_an_active_persona(): void
    {
        // An account with NO persona at all (a factory user gets a
        // default persona -- delete it, so `ActingPersona::current()`
        // answers null and the upload must be refused).
        $user = User::factory()->create();
        $this->actingAs($user);
        PersonaTest::personaOf($user)->delete();

        $component = Livewire::test(Editor::class);
        $component->set('mediaFile', UploadedFile::fake()->image('wave.png', 10, 10));

        // The Livewire harness swallows exceptions thrown inside
        // `call()` -- call the hook DIRECTLY (the documented
        // pattern for observing the exception).
        try {
            $component->instance()->updatedMediaFile();
            $this->fail('Expected a ValidationException.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('mediaFile', $e->errors());
        }
    }
}
