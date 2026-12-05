<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Jobs\ProcessTrackAudio;
use App\Livewire\Tracks\Show;
use App\Livewire\Tracks\Upload as TrackUpload;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

class TrackUploadTest extends TestCase
{
    use RefreshDatabase;

    private function makeTrack(User $user, bool $isPublic = true, ?bool $isDownloadable = null): Track
    {
        $factory = Track::factory()->for(PersonaTest::personaOf($user));
        if ($isDownloadable === false) {
            $factory = $factory->notDownloadable();
        }

        return $factory->create([
            'audio_path' => 'tracks/upload-'.$user->id.'.wav',
            'mime_type' => 'audio/wav',
            'is_public' => $isPublic,
            'duration_ms' => 1000,
        ]);
    }

    private function fakeAudio(string $audioName = 'beat.mp3', int $sizeKb = 100, string $mime = 'audio/mpeg'): UploadedFile
    {
        $file = UploadedFile::fake()->create($audioName, $sizeKb, $mime);

        // `create()` only reports a fake size — the underlying
        // tmpfile is empty. The post-store size check in
        // Upload::save() would then trip on a 0-byte stored file.
        // We pad the temp file with the requested number of bytes
        // so `Storage::fake('public')` ends up with content too.
        file_put_contents($file->getRealPath(), str_repeat('a', $sizeKb * 1024));

        return $file;
    }

    private function fakeCover(string $name = 'cover.jpg', int $sizeKb = 50, string $mime = 'image/jpeg'): UploadedFile
    {
        $file = UploadedFile::fake()->image($name, 500, 500)->mimeType($mime);
        file_put_contents($file->getRealPath(), str_repeat('b', $sizeKb * 1024));

        return $file;
    }

    public function test_guests_cannot_upload(): void
    {
        $response = $this->get(route('tracks.upload'));

        $response->assertRedirect(route('login'));
    }

    public function test_upload_page_renders_with_a_sticky_top_header(): void
    {
        // Pin the UX contract: the /upload page is a tall form
        // (audio file + cover + title + description + tags +
        // public toggle + buttons). Without a sticky top bar the
        // user has to scroll all the way back up to reach
        // Stream / Upload / Library while filling in fields.
        //
        // The fix is on the shared `layouts/app` header: pass
        // `:sticky="request()->routeIs('tracks.upload')"` to the
        // `<flux:header>` call site. The flux:header stub at
        // resources/views/flux/header.blade.php reacts to the
        // prop by injecting `x-data` and `x-bind:style` whose
        // value contains the literal `offsetTop` (it's how the
        // stub pins the element via `position: sticky; top:
        // $el.offsetTop + 'px'`). On non-upload routes the
        // attribute is rendered as an empty string and the stub
        // does NOT inject those bindings.
        //
        // We assert against the *markup shape* (rather than the
        // rendered position) so the test doesn't depend on
        // Alpine having initialised or on the actual element
        // being sticky at the moment of the HTTP response —
        // both are runtime concerns the framework owns.
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('tracks.upload'));

        $response->assertOk();
        // The header is a plain <header> with the CSS
        // `sticky top-0` classes now (it used to be the
        // flux:header stub, which emitted an `offsetTop`
        // JS binding for its `sticky` prop). The marker is
        // the sticky utility pair next to the header's
        // data-test attribute.
        $response->assertSee('data-test="app-header"', escape: false);
        $response->assertSee('sticky top-0', escape: false);
    }

    public function test_header_is_sticky_on_dashboard_too(): void
    {
        // Global sticky contract: the top header is pinned
        // on every authed-app page (not just /upload) so the
        // user can reach Stream / Upload / Library / the
        // team switcher without scrolling back to the top
        // of a long list. The previous test name
        // "test_upload_page_sticky_marker_appears_only_on_this_route"
        // and its assertions described the inverse contract
        // (sticky ONLY on /upload) -- that contract is now
        // replaced. The marker is the sticky utility pair on
        // the header element, so its presence on the
        // dashboard pins the new "every page" behaviour.
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee('data-test="app-header"', escape: false);
        $response->assertSee('sticky top-0', escape: false);
    }

    public function test_upload_form_renders_inside_a_bordered_container(): void
    {
        // The upload form is a tall, dense block of fields
        // (audio file, cover image, title, description, tags,
        // public toggle, submit). Without a visible border the
        // form feels like it bleeds into the surrounding
        // background, especially on the dark theme where the
        // input chips already sit on a near-identical
        // background. The contract: the <form> element on
        // /upload must carry `rounded-lg border border-zinc-200
        // dark:border-zinc-700` so the form is framed as its
        // own card. Pin both class substrings (the light and
        // dark border colors) so a future refactor that
        // drops either one fails this test.
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('tracks.upload'));

        $response->assertOk();
        $response->assertSee('rounded-lg border border-zinc-200', escape: false);
        $response->assertSee('dark:border-zinc-700', escape: false);
    }

    public function test_upload_form_has_bottom_margin_so_its_border_sits_clear_of_the_global_player(): void
    {
        // The global player is a fixed-position bar that pins
        // to the bottom of the viewport (~76 px tall) with a
        // drop shadow that makes it visually heavier than
        // its pixel height. The layouts.landing main
        // element already reserves player-height + 0.5 rem
        // at the bottom of the scroll area, but on /upload
        // the last row of content is the BOTTOM BORDER of
        // the bordered form card, and any gap less than
        // ~5 rem makes the form's border read as a
        // continuation of the player bar, not a separate
        // element. The contract: the <form> on /upload
        // must carry a generous `mb-` class (>= 5 rem /
        // 80 px) so the form's bottom border sits clearly
        // above the player with a noticeable strip of
        // background between them. We pin the actual value
        // `mb-20` (5 rem) so a future refactor that drops
        // it back down fails this test.
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('tracks.upload'));

        $response->assertOk();
        $response->assertSee('mb-20', escape: false);
    }

    public function test_edit_modal_has_two_tabs(): void
    {
        // The edit track modal is split into two
        // tabs: "Details" (the every-day fields)
        // and "Advanced" (the per-track permission
        // flags, currently just downloads). The
        // contract: both tabs must be present in
        // the modal markup so the user can switch
        // between them, and the tablist must
        // carry the role/tab role attributes
        // for screen-reader / keyboard nav.
        $owner = User::factory()->create();
        $track = $this->makeTrack($owner);

        $html = Livewire::actingAs($owner)
            ->test(Show::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
            ->call('openEditModal')
            ->html();

        $this->assertStringContainsString('data-test="edit-tabs"', $html);
        $this->assertStringContainsString('data-test="edit-tab-details"', $html);
        $this->assertStringContainsString('data-test="edit-tab-advanced"', $html);
        $this->assertStringContainsString('role="tablist"', $html);
        $this->assertStringContainsString('role="tab"', $html);
        $this->assertStringContainsString('data-test="edit-tab-panel-details"', $html);
        $this->assertStringContainsString('data-test="edit-tab-panel-advanced"', $html);
    }

    public function test_edit_modal_advanced_tab_has_allow_downloads_checkbox(): void
    {
        // The "Allow downloads" checkbox lives on
        // the Advanced tab. It is bound to
        // `editIsDownloadable` on the Livewire
        // component and persists the boolean to
        // the track's `is_downloadable` column
        // on save. The checkbox must be
        // pre-checked by default (matches the
        // migration default of `true`) and the
        // existing value of the track must be
        // reflected when the modal is opened.
        $owner = User::factory()->create();
        $track = $this->makeTrack($owner, isPublic: true, isDownloadable: false);

        $component = Livewire::actingAs($owner)
            ->test(Show::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
            ->call('openEditModal');

        $this->assertFalse($component->get('editIsDownloadable'));

        // A track with the default (true) value
        // also seeds the checkbox correctly.
        $track2 = $this->makeTrack($owner, isPublic: true);
        $component2 = Livewire::actingAs($owner)
            ->test(Show::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track2])
            ->call('openEditModal');

        $this->assertTrue($component2->get('editIsDownloadable'));
    }

    public function test_checkbox_labels_are_inline_next_to_their_checkboxes(): void
    {
        // Both checkboxes in the edit modal
        // (Public on the Details tab, Allow
        // downloads on the Advanced tab) must
        // render with their labels INLINE
        // (horizontally next to the checkbox)
        // rather than stacked below it. The
        // description text flows underneath the
        // label. This uses Flux's `variant="inline"`
        // on the wrapping `<flux:field>`, which
        // switches the layout from a vertical
        // stack to a 2-column grid
        // (`auto_1fr`) with the description on a
        // second row. Pin the grid class so a
        // future refactor that drops the
        // `inline` variant reverts the visual
        // back to stacked and trips this test.
        $owner = User::factory()->create();
        $track = $this->makeTrack($owner);

        $component = Livewire::actingAs($owner)
            ->test(Show::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
            ->call('openEditModal');

        $html = (string) $component->html();

        // The Public checkbox is on the Details
        // tab; the Allow downloads checkbox is
        // on the Advanced tab. Both must be
        // wrapped in a `<ui-field>` with Flux's
        // inline-variant grid classes. We assert
        // the key class that the `inline` variant
        // adds and the `block` variant does not:
        // `grid-cols-[auto_1fr]` puts the
        // checkbox in the auto column and the
        // label in the remaining 1fr.
        $this->assertGreaterThanOrEqual(
            2,
            substr_count($html, 'grid-cols-[auto_1fr]'),
            'Both checkboxes (Public and Allow downloads) must use the inline variant so their labels sit next to the checkbox instead of stacked below it.',
        );
    }

    public function test_edit_modal_advanced_tab_has_slug_input(): void
    {
        // The "URL slug" field lives on the
        // Advanced tab (the same tab as Allow
        // downloads). It is bound to
        // `editSlug` on the Livewire component
        // and persists the value to the track's
        // `slug` column on save. The field is
        // pre-filled with the current slug when
        // the modal opens. The `wire:model.live
        // .debounce.300ms` modifier is what
        // wires the `updatedEditSlug` hook
        // to fire 300 ms after the user stops
        // typing; the hook runs `Str::slug()`
        // to normalise capitals, spaces, and
        // punctuation into the canonical
        // `lowercase-and-hyphens` form.
        $owner = User::factory()->create();
        $track = $this->makeTrack($owner);

        $component = Livewire::actingAs($owner)
            ->test(Show::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
            ->call('openEditModal');

        $this->assertSame($track->slug, $component->get('editSlug'));

        $html = (string) $component->html();
        $this->assertStringContainsString('data-test="edit-slug"', $html);
        $this->assertStringContainsString('wire:model.live.debounce.300ms="editSlug"', $html);
    }

    public function test_slug_sanitizer_normalises_capitals_spaces_and_punctuation(): void
    {
        // The `updatedEditSlug` Livewire hook
        // runs `Str::slug()` on every change
        // (after the 300 ms debounce), so the
        // value persisted to the DB is the
        // canonical form regardless of what
        // the user types. Typing capitals,
        // spaces, or punctuation all get
        // collapsed to lowercase + hyphens.
        // We invoke the sanitizer via the
        // public lifecycle hook method
        // (`updatedEditSlug` is a public
        // method on the component, and
        // `->call(...)` works for any public
        // method, including lifecycle hooks
        // when the component instance is
        // reached directly). For testing
        // convenience we just call the
        // underlying Str::slug behaviour
        // through the component's exposed
        // `updated*` method via direct
        // property mutation + re-render.
        $owner = User::factory()->create();
        $track = $this->makeTrack($owner);

        $component = Livewire::actingAs($owner)
            ->test(Show::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
            ->call('openEditModal')
            ->set('editSlug', 'My Cool Track! #2');

        // Livewire's `set()` fires the
        // `updated*` lifecycle hook with the
        // new value, and the hook's body
        // runs `Str::slug($value)` and
        // assigns it back to the property.
        // The final property value is the
        // sanitised form.
        $this->assertSame('my-cool-track-2', $component->get('editSlug'));
    }

    public function test_save_edit_persists_a_new_slug(): void
    {
        // Round-trip: edit the slug, save, the
        // track's `slug` column flips to the
        // new value. The next time the track
        // is fetched by slug, the new value
        // is what's on the row.
        $owner = User::factory()->create();
        $track = $this->makeTrack($owner);
        $oldSlug = $track->slug;

        $this->assertNotSame('renamed-slug', $oldSlug);

        Livewire::actingAs($owner)
            ->test(Show::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
            ->call('openEditModal')
            ->set('editSlug', 'renamed-slug')
            ->call('saveEdit')
            ->assertHasNoErrors();

        $fresh = $track->fresh();
        $this->assertSame('renamed-slug', $fresh->slug);
    }

    public function test_save_edit_with_a_blank_slug_fails_validation(): void
    {
        // The slug field is `required`. An
        // empty value must trip validation
        // and the slug must not be persisted
        // (the existing value is preserved).
        $owner = User::factory()->create();
        $track = $this->makeTrack($owner);
        $originalSlug = $track->slug;

        Livewire::actingAs($owner)
            ->test(Show::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
            ->call('openEditModal')
            // Bypass the sanitizer by setting
            // the property AFTER the modal is
            // open. `set('editSlug', '')` would
            // route through the sanitizer hook
            // (which would set it to '' too,
            // because Str::slug('') === ''),
            // but the `required` validation
            // rule must still catch the empty
            // value. We assert that here.
            ->set('editSlug', '')
            ->call('saveEdit')
            ->assertHasErrors(['editSlug' => 'required']);

        $this->assertSame($originalSlug, $track->fresh()->slug);
    }

    public function test_save_edit_normalises_invalid_characters_via_the_sanitizer(): void
    {
        // The `updatedEditSlug` sanitizer
        // runs `Str::slug()` on every change,
        // so the value that reaches the
        // validation rule is already in
        // canonical `lowercase-and-hyphens`
        // form. This is the user-facing
        // safety net: even if a paste /
        // autocomplete injects capitals,
        // spaces, or punctuation, save
        // succeeds and the stored slug is
        // the cleaned-up version. The regex
        // validation rule is the backstop
        // for a future refactor that forgets
        // to call the sanitizer.
        $owner = User::factory()->create();
        $track = $this->makeTrack($owner);

        $cases = [
            'UPPERCASE' => 'uppercase',
            'has spaces' => 'has-spaces',
            'with!punct' => 'withpunct',
            '-leading' => 'leading',
            'trailing-' => 'trailing',
            'double--hyphen' => 'double-hyphen',
        ];

        foreach ($cases as $input => $expectedSanitised) {
            // The factory slug is auto-generated
            // so we don't know it in advance;
            // use the test track's current
            // slug to confirm round-trip.
            $originalSlug = $track->fresh()->slug;

            Livewire::actingAs($owner)
                ->test(Show::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
                ->call('openEditModal')
                ->set('editSlug', $input)
                ->call('saveEdit')
                ->assertHasNoErrors();

            // The DB column holds the
            // sanitised form.
            $this->assertSame(
                $expectedSanitised,
                $track->fresh()->slug,
                "Input '{$input}' should sanitise to '{$expectedSanitised}'.",
            );
        }
    }

    public function test_save_edit_with_duplicate_slug_fails_validation(): void
    {
        // The `tracks` table has a global
        // UNIQUE constraint on `slug` (see
        // the original
        // create_tracks_table migration).
        // The validation rule mirrors that
        // constraint, scoped to ignore the
        // current track. Attempting to
        // rename track B to track A's slug
        // (whether A and B belong to the
        // same owner or different owners)
        // must fail validation BEFORE the
        // DB write — otherwise the unique
        // constraint would throw a
        // raw SQLSTATE 23000 mid-save.
        $owner = User::factory()->create();
        $first = $this->makeTrack($owner);
        $second = $this->makeTrack($owner);

        $this->assertNotSame($first->slug, $second->slug);

        Livewire::actingAs($owner)
            ->test(Show::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $second])
            ->call('openEditModal')
            ->set('editSlug', $first->slug)
            ->call('saveEdit')
            ->assertHasErrors(['editSlug' => 'unique']);

        $this->assertSame($second->slug, $second->fresh()->slug);
    }

    public function test_save_edit_allows_keeping_the_same_slug(): void
    {
        // The unique rule ignores the current
        // track's id (`->ignore($this->track->
        // id)`), so opening the edit modal and
        // saving without changing the slug is
        // a no-op for the slug column. The
        // round-trip works because the
        // `Rule::unique(...)->ignore(...)` is
        // scoped to the current row, not the
        // current value.
        $owner = User::factory()->create();
        $track = $this->makeTrack($owner);
        $originalSlug = $track->slug;

        Livewire::actingAs($owner)
            ->test(Show::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
            ->call('openEditModal')
            ->set('editSlug', $originalSlug)
            ->call('saveEdit')
            ->assertHasNoErrors();

        $this->assertSame($originalSlug, $track->fresh()->slug);
    }

    public function test_save_edit_persists_is_downloadable(): void
    {
        // The "Allow downloads" flag on the
        // Advanced tab must round-trip through
        // the form: uncheck it, save, the
        // track's is_downloadable column flips
        // to false. Re-check and save, it flips
        // back to true. The DB column is the
        // source of truth, not the form state.
        $owner = User::factory()->create();
        $track = $this->makeTrack($owner, isPublic: true);

        $this->assertTrue($track->is_downloadable);

        Livewire::actingAs($owner)
            ->test(Show::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
            ->call('openEditModal')
            ->set('editIsDownloadable', false)
            ->call('saveEdit')
            ->assertHasNoErrors();

        $this->assertFalse($track->fresh()->is_downloadable);

        Livewire::actingAs($owner)
            ->test(Show::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track->fresh()])
            ->call('openEditModal')
            ->set('editIsDownloadable', true)
            ->call('saveEdit')
            ->assertHasNoErrors();

        $this->assertTrue($track->fresh()->is_downloadable);
    }

    public function test_happy_path_persists_track_and_files_on_disk(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');
        Bus::fake();

        $user = User::factory()->create();
        $audio = $this->fakeAudio();
        $cover = $this->fakeCover();

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $audio)
            ->set('cover', $cover)
            ->set('title', 'Sunset Drive')
            ->set('description', 'A warm lo-fi cut.')
            ->set('tags', 'lofi, chill, sunset, chill') // intentional dup + whitespace
            ->set('visibility', 'public')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('tracks.show', ['persona' => PersonaTest::personaOf($user), 'track' => 'sunset-drive']));

        $track = Track::withoutGlobalScope('processed')->first();
        $this->assertNotNull($track);
        $this->assertSame('Sunset Drive', $track->title);
        $this->assertSame('A warm lo-fi cut.', $track->description);
        $this->assertSame(PersonaTest::personaOf($user)->id, $track->persona_id);
        $this->assertSame('sunset-drive', $track->slug);
        $this->assertSame('audio/mpeg', $track->mime_type);
        $this->assertSame($audio->getSize(), $track->size_bytes);
        $this->assertTrue($track->is_public);
        $this->assertSame(['lofi', 'chill', 'sunset'], $track->tags);

        Storage::disk('tracks')->assertExists($track->audio_path);
        $this->assertFalse(
            Storage::disk('public')->exists($track->audio_path),
            'The audio must not be written to the public disk.',
        );
        $this->assertNotNull($track->cover_image_path);
        Storage::disk('public')->assertExists($track->cover_image_path);
    }

    public function test_it_redirects_to_the_track_page_after_upload(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');
        Bus::fake();

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('title', 'Test Track')
            ->call('save')
            ->assertRedirect(route('tracks.show', ['persona' => PersonaTest::personaOf($user), 'track' => 'test-track']));
    }

    public function test_it_increments_user_tracks_count(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');
        Bus::fake();

        $user = User::factory()->create();
        $this->assertSame(0, PersonaTest::personaOf($user)->fresh()->tracks_count);

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('title', 'Count Test')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(1, PersonaTest::personaOf($user)->fresh()->tracks_count);
    }

    public function test_job_is_dispatched_with_the_track_id(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');
        Bus::fake();

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('title', 'Job Test')
            ->call('save');

        Bus::assertDispatched(ProcessTrackAudio::class, function (ProcessTrackAudio $job): bool {
            return $job->trackId === Track::withoutGlobalScope('processed')->first()->id;
        });
    }

    public function test_it_rejects_disallowed_audio_mimes(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');
        Bus::fake();

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            // .mp3 extension with a text/plain MIME — the rule must reject
            // this regardless of the client-supplied filename.
            ->set('audio', $this->fakeAudio('beat.mp3', 100, 'text/plain'))
            ->set('title', 'Bad MIME')
            ->call('save')
            ->assertHasErrors(['audio']);

        $this->assertSame(0, Track::count());
    }

    public function test_it_rejects_oversized_audio(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');
        Bus::fake();

        $user = User::factory()->create();
        // config('media.audio.max_bytes') defaults to 50 MB = 51200 KB.
        // 60 MB exceeds it.
        $oversized = $this->fakeAudio('huge.mp3', 60 * 1024, 'audio/mpeg');

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $oversized)
            ->set('title', 'Big File')
            ->call('save')
            ->assertHasErrors(['audio']);

        $this->assertSame(0, Track::count());
    }

    public function test_it_requires_a_title(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');
        Bus::fake();

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('title', '')
            ->call('save')
            ->assertHasErrors(['title']);

        $this->assertSame(0, Track::count());
    }

    public function test_it_rejects_disallowed_cover_mime(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');
        Bus::fake();

        $user = User::factory()->create();
        // .jpg extension with a gif MIME — same trick as the audio test.
        $gifCover = UploadedFile::fake()->image('cover.jpg', 500, 500)->mimeType('image/gif');

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('cover', $gifCover)
            ->set('title', 'Bad Cover')
            ->call('save')
            ->assertHasErrors(['cover']);
    }

    public function test_cover_is_optional(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');
        Bus::fake();

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('title', 'No Cover')
            ->call('save')
            ->assertHasNoErrors();

        $track = Track::withoutGlobalScope('processed')->first();
        $this->assertNull($track->cover_image_path);
    }

    public function test_description_and_tags_are_optional(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');
        Bus::fake();

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('title', 'Bare Minimum')
            ->set('description', '')
            ->set('tags', '')
            ->call('save')
            ->assertHasNoErrors();

        $track = Track::withoutGlobalScope('processed')->first();
        $this->assertNull($track->description);
        $this->assertSame([], $track->tags);
    }

    public function test_verify_file_persisted_throws_when_file_missing(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/could not be saved to disk/');

        $component = new TrackUpload;
        $component->verifyFilePersisted('audio/does-not-exist.mp3', 100, 'audio file', 'tracks');
    }

    public function test_verify_file_persisted_throws_when_size_mismatches(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');
        Storage::disk('tracks')->put('audio/short.mp3', 'tiny');

        $component = new TrackUpload;
        try {
            $component->verifyFilePersisted('audio/short.mp3', 9999, 'audio file', 'tracks');
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (\RuntimeException $e) {
            // The partial file should be removed so it doesn't
            // masquerade as a valid upload later.
            $this->assertFalse(
                Storage::disk('tracks')->exists('audio/short.mp3'),
                'Size-mismatched file should be removed from disk.',
            );
            $this->assertStringContainsString('corrupt', $e->getMessage());
        }
    }

    public function test_verify_file_persisted_succeeds_when_size_matches(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');
        Storage::disk('tracks')->put('audio/ok.mp3', str_repeat('a', 1024));

        $component = new TrackUpload;
        $component->verifyFilePersisted('audio/ok.mp3', 1024, 'audio file', 'tracks');

        // No exception = success. File should still be there.
        $this->assertTrue(Storage::disk('tracks')->exists('audio/ok.mp3'));
    }

    public function test_upload_does_not_delete_existing_audio_files(): void
    {
        // Regression: the user lost their audio library because
        // something outside the app emptied the public disk. The
        // upload flow itself must NEVER touch any other file on
        // the public disk.
        Storage::fake('public');
        Storage::fake('tracks');
        Bus::fake();

        // Pre-existing file that must survive the upload.
        $existing = 'audio/already-here.mp3';
        Storage::disk('public')->put($existing, str_repeat('z', 4096));

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('title', 'New Track')
            ->call('save')
            ->assertHasNoErrors();

        $track = Track::withoutGlobalScope('processed')->first();
        $this->assertNotSame($existing, $track->audio_path);
        $this->assertTrue(
            Storage::disk('public')->exists($existing),
            'Upload must not delete pre-existing files in the public disk.',
        );
    }

    public function test_upload_with_corrupt_cover_deletes_partial_file_and_throws(): void
    {
        // Even if the audio store succeeds, a corrupt cover must
        // not leave a partial file behind. The verify step deletes
        // the partial cover, then throws.
        Storage::fake('public');
        Storage::fake('tracks');
        Bus::fake();

        // Direct unit test of the verify helper, since the fake
        // disk + Livewire plumbing makes the size mismatch hard
        // to inject reliably from a feature test.
        Storage::disk('public')->put('covers/partial.jpg', 'tiny');

        $component = new TrackUpload;
        try {
            $component->verifyFilePersisted('covers/partial.jpg', 99999, 'cover image', 'public');
            $this->fail('Expected RuntimeException.');
        } catch (\RuntimeException) {
            $this->assertFalse(
                Storage::disk('public')->exists('covers/partial.jpg'),
                'Partial cover should be removed on size mismatch.',
            );
        }
    }

    public function test_cover_max_size_is_50_mb(): void
    {
        // The user asked: "increase the
        // size of cover image to 50mb".
        // The cap is centralised in
        // `config/media.php` so a single
        // change there propagates to:
        //   - the upload form's server-side
        //     `max:` rule
        //   - the edit form's server-side
        //     `max:` rule
        //   - the upload form's "Max
        //     <size>" hint
        //   - the edit form's "Max size:
        //     <size>" hint
        // This test pins the value so a
        // future refactor that drops it
        // back to 2 MB (the original MVP
        // value) fails in CI before the
        // user notices.
        $this->assertSame(
            50 * 1024 * 1024,
            (int) config('media.cover.max_bytes'),
            'Cover image upload cap must be 50 MB (config/media.php) so users can upload high-resolution album art without pre-shrinking',
        );
    }

    public function test_it_accepts_a_just_under_50_mb_cover(): void
    {
        // 49 MB is just under the 50 MB
        // cap. The old 2 MB cap would
        // reject this; the new 50 MB cap
        // must accept it. We use 49 MB
        // (not exactly 50) because the
        // validator's `max:N` rule allows
        // up to and including N KB, but
        // staying one MB under keeps the
        // test resilient to future
        // rounding in either the rule
        // expression or the fake file's
        // byte count.
        Storage::fake('public');
        Storage::fake('tracks');
        Bus::fake();

        $user = User::factory()->create();
        $bigCover = $this->fakeCover('big.jpg', 49 * 1024, 'image/jpeg');

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('cover', $bigCover)
            ->set('title', 'Big Cover')
            ->call('save')
            ->assertHasNoErrors(['cover']);

        // The track was just uploaded, so it is still being
        // processed -- the `processed` global scope hides it.
        $this->assertSame(1, Track::withoutGlobalScope('processed')->count());
    }

    public function test_cover_rule_uses_a_kilobyte_value_matching_50_mb(): void
    {
        // The component's `cover` rule
        // uses Laravel's `max:N` syntax
        // where N is in KILOBYTES. With
        // the cap at 50 MB = 51200 KB,
        // the rule string must be
        // `max:51200` -- not `max:50`
        // (which would cap at 50 KB and
        // reject every cover ever) and
        // not `max:52428800` (which
        // would be in BYTES and reject
        // every cover ever).
        //
        // This is a unit-style guard
        // against the most likely
        // future regression: someone
        // changes the config to expose
        // bytes but forgets to convert
        // to KB in the rule builder, or
        // someone hard-codes a magic
        // number instead of reading the
        // config.
        //
        // We can't easily test the
        // end-to-end rejection via
        // Livewire because Livewire's
        // `WithFileUploads` trait
        // intercepts the file during
        // `->set('cover', ...)` and
        // applies its own
        // `temporary_file_upload` rules
        // (which are also 50 MB / 51200
        // KB). When that helper rejects
        // a file, the property is
        // silently set to null (not an
        // error in the bag), and the
        // component-level `max:` rule
        // never gets a chance to fire.
        // The cover field is `nullable`,
        // so a null cover is a valid
        // state and `save()` succeeds
        // with no cover. The audio
        // field is `required`, which is
        // why the analogous
        // `test_it_rejects_oversized_audio`
        // works -- the rejected audio
        // trips the `required` rule, not
        // the `max:` rule.
        //
        // We therefore test the
        // CONTRACT -- the rule's
        // numeric value matches the
        // config -- and trust Laravel's
        // well-tested `max:` validator
        // to actually reject files
        // above the threshold.
        $component = new TrackUpload;
        $rules = $component->rules();

        $this->assertContains(
            'max:'.(int) ceil(50 * 1024 * 1024 / 1024),
            $rules['cover'],
            'cover rule must contain max:51200 (50 MB in KB) -- matches config(media.cover.max_bytes)',
        );
    }

    public function test_upload_page_displays_50_mb_cover_max_in_helper_text(): void
    {
        // The form's "Max <size>" hint
        // under the cover input must
        // reflect the new cap. The
        // value comes from
        // `config('media.cover.max_bytes')`
        // via `HumanFileSize::forHumans()`
        // so a future bump to e.g.
        // 100 MB won't need a separate
        // view change -- but this test
        // pins the contract that the
        // value IS read from config and
        // rendered in the form, so a
        // future refactor that hard-
        // codes "2 MB" in the view
        // fails in CI.
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->assertSee('50 MB', false);
    }
}
