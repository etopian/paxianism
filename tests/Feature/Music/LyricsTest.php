<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Stream\Index as StreamIndex;
use App\Livewire\Tracks\LyricsModal;
use App\Livewire\Tracks\Show as TracksShow;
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

/**
 * Coverage for the lyrics feature:
 *
 *   - the `lyrics` column on the tracks table
 *   - the "Lyrics" tab in the edit track modal (owner only)
 *   - the lyrics modal (a layout-level component every "Lyrics"
 *     button opens)
 *   - the "Lyrics" button on the track page and on the track card
 */
class LyricsTest extends TestCase
{
    use RefreshDatabase;

    private function fakeAudio(string $audioName = 'beat.mp3', int $sizeKb = 100, string $mime = 'audio/mpeg'): UploadedFile
    {
        $file = UploadedFile::fake()->create($audioName, $sizeKb, $mime);
        file_put_contents($file->getRealPath(), str_repeat('a', $sizeKb * 1024));

        return $file;
    }

    public function test_the_upload_form_offers_the_lyrics_modal(): void
    {
        $user = User::factory()->create();

        $html = Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->assertOk()
            ->html();

        $this->assertStringContainsString(
            'data-test="upload-lyrics-open"',
            $html,
            'The upload form must offer the lyrics modal',
        );

        $this->assertStringContainsString(
            'show-track-lyrics-compose',
            $html,
            'The "Add lyrics" button must dispatch the compose event the lyrics modal listens for',
        );
    }

    public function test_the_lyrics_modal_opens_in_compose_mode(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(LyricsModal::class)
            ->call('openComposer', 'Half written')
            ->assertSet('open', true)
            ->assertSet('composing', true)
            ->assertSet('draft', 'Half written');
    }

    public function test_the_lyrics_modal_hands_the_composed_lyrics_back(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(LyricsModal::class)
            ->call('openComposer')
            ->set('draft', "Verse one\nVerse two")
            ->call('applyLyrics')
            ->assertDispatched('lyrics-composed', lyrics: "Verse one\nVerse two")
            ->assertSet('open', false)
            ->assertSet('composing', false);
    }

    public function test_cancelling_the_composer_keeps_the_lyrics_untouched(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(LyricsModal::class)
            ->call('openComposer', 'Something')
            ->set('draft', 'Something else')
            ->call('close')
            ->assertNotDispatched('lyrics-composed')
            ->assertSet('open', false)
            ->assertSet('draft', '');
    }

    public function test_the_upload_form_takes_the_composed_lyrics(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->dispatch('lyrics-composed', lyrics: "Verse one\nVerse two")
            ->assertSet('lyrics', "Verse one\nVerse two");
    }

    public function test_the_upload_form_saves_the_lyrics_with_the_track(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');
        Bus::fake();

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('title', 'Lyrics Test')
            ->dispatch('lyrics-composed', lyrics: "Verse one\nVerse two")
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame("Verse one\nVerse two", Track::withoutGlobalScope('processed')->firstOrFail()->lyrics);
    }

    public function test_empty_lyrics_are_stored_as_null(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');
        Bus::fake();

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('title', 'No Lyrics')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNull(Track::withoutGlobalScope('processed')->firstOrFail()->lyrics);
    }

    public function test_a_track_can_hold_lyrics(): void
    {
        $track = Track::factory()->create(['lyrics' => "First line\nSecond line"]);

        $this->assertSame("First line\nSecond line", $track->fresh()->lyrics);
    }

    public function test_the_owner_can_edit_the_lyrics_from_the_edit_modal(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();

        $this->actingAs($owner);

        Livewire::test(TracksShow::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
            ->call('openEditModal')
            ->assertSet('editLyrics', '')
            ->set('editLyrics', "Verse one\nVerse two")
            ->call('saveEdit')
            ->assertHasNoErrors();

        $this->assertSame("Verse one\nVerse two", $track->fresh()->lyrics);
    }

    public function test_editing_the_lyrics_keeps_the_other_fields_intact(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'title' => 'Midnight Drive',
            'description' => 'A late night drive.',
        ]);

        $this->actingAs($owner);

        Livewire::test(TracksShow::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
            ->call('openEditModal')
            ->set('editLyrics', 'La la la')
            ->call('saveEdit');

        $fresh = $track->fresh();

        $this->assertSame('La la la', $fresh->lyrics);
        $this->assertSame('Midnight Drive', $fresh->title);
        $this->assertSame('A late night drive.', $fresh->description);
    }

    public function test_clearing_the_lyrics_stores_null(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create(['lyrics' => 'Something']);

        $this->actingAs($owner);

        Livewire::test(TracksShow::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
            ->call('openEditModal')
            ->set('editLyrics', '   ')
            ->call('saveEdit');

        $this->assertNull($track->fresh()->lyrics, 'Empty lyrics are stored as NULL, not as an empty string.');
    }

    public function test_a_non_owner_cannot_edit_the_lyrics(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create(['lyrics' => 'Original']);

        $this->actingAs($other);

        Livewire::test(TracksShow::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
            ->call('openEditModal')
            ->assertSet('showEditModal', false)
            ->call('saveEdit');

        $this->assertSame('Original', $track->fresh()->lyrics);
    }

    public function test_the_edit_modal_has_a_lyrics_tab(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();

        $html = Livewire::actingAs($owner)
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
            ->html();

        $this->assertStringContainsString('data-test="edit-tab-lyrics"', $html);
        $this->assertStringContainsString('data-test="edit-tab-panel-lyrics"', $html);
        $this->assertStringContainsString('data-test="edit-lyrics"', $html);
    }

    public function test_the_lyrics_modal_shows_the_lyrics(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'title' => 'Midnight Drive',
            'lyrics' => "Verse one\nVerse two",
        ]);

        $component = Livewire::test(LyricsModal::class)
            ->call('openLyrics', $track->id)
            ->assertSet('open', true)
            ->assertSet('trackTitle', 'Midnight Drive')
            ->assertSet('lyrics', "Verse one\nVerse two");

        $this->assertStringContainsString('data-test="lyrics-modal-text"', $component->html());
    }

    public function test_the_lyrics_modal_says_so_when_a_track_has_no_lyrics(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();

        $component = Livewire::test(LyricsModal::class)
            ->call('openLyrics', $track->id)
            ->assertSet('open', true);

        $this->assertStringContainsString('data-test="lyrics-modal-empty"', $component->html());
    }

    public function test_the_lyrics_modal_closes_again(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create(['lyrics' => 'Something']);

        Livewire::test(LyricsModal::class)
            ->call('openLyrics', $track->id)
            ->assertSet('open', true)
            ->call('close')
            ->assertSet('open', false)
            ->assertSet('trackId', null);
    }

    public function test_the_lyrics_modal_ignores_a_missing_track(): void
    {
        Livewire::test(LyricsModal::class)
            ->call('openLyrics', 999999)
            ->assertSet('open', false);
    }

    public function test_the_track_page_has_a_lyrics_button_next_to_the_follow_button(): void
    {
        $owner = User::factory()->create();
        $visitor = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();

        $html = Livewire::actingAs($visitor)
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
            ->html();

        $this->assertStringContainsString('data-test="follow-button"', $html);
        $this->assertStringContainsString('data-test="lyrics-button"', $html);

        // The button opens the layout-level modal.
        $this->assertStringContainsString('show-track-lyrics', $html);
    }

    public function test_the_track_card_shows_a_lyrics_button_when_the_track_has_lyrics(): void
    {
        $owner = User::factory()->create();
        $withLyrics = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'title' => 'Has Lyrics',
            'lyrics' => 'La la la',
        ]);
        $withoutLyrics = Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'No Lyrics']);

        $html = Livewire::actingAs($owner)
            ->test(StreamIndex::class)
            ->html();

        // The card of the track WITH lyrics carries the button,
        // the one without does not (an empty lyrics button would
        // only clutter the feed).
        $this->assertStringContainsString('data-test="track-card-soundcloud-lyrics"', $html);
        $this->assertStringContainsString('show-track-lyrics', $html);

        $this->assertSame(
            1,
            substr_count($html, 'data-test="track-card-soundcloud-lyrics"'),
            'Only the track that actually has lyrics gets the button.',
        );
    }
}
