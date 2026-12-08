<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Enums\TrackLicense;
use App\Livewire\Actions\PostComment;
use App\Livewire\Tracks\ShareModal;
use App\Livewire\Tracks\Upload as TrackUpload;
use App\Models\Genre;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The upload form -- the SoundCloud-style one.
 *
 * The form collects more than the audio file: the artwork, the
 * title, the permalink, the main artist(s), the genre, the tags,
 * the description, the visibility (public / private / scheduled),
 * the permission switches, the advanced details, the preview clip
 * and the licensing choice.
 *
 * Every one of them has to survive the round trip into the
 * `tracks` row (and the `genres` catalogue).
 */
class TrackUploadFormTest extends TestCase
{
    use RefreshDatabase;

    private function fakeAudio(string $audioName = 'beat.mp3', int $sizeKb = 100, string $mime = 'audio/mpeg'): UploadedFile
    {
        $file = UploadedFile::fake()->create($audioName, $sizeKb, $mime);
        file_put_contents($file->getRealPath(), str_repeat('a', $sizeKb * 1024));

        return $file;
    }

    private function fakeCover(string $name = 'cover.jpg', int $sizeKb = 50, string $mime = 'image/jpeg'): UploadedFile
    {
        $file = UploadedFile::fake()->image($name, 500, 500)->mimeType($mime);
        file_put_contents($file->getRealPath(), str_repeat('b', $sizeKb * 1024));

        return $file;
    }

    public function test_the_form_renders_every_field_of_the_soundcloud_upload_form(): void
    {
        $user = User::factory()->create();
        Genre::factory()->create(['name' => 'Hip-Hop', 'slug' => 'hip-hop']);

        $html = Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->assertOk()
            ->html();

        // The artwork picker.
        $this->assertStringContainsString('data-test="upload-artwork"', $html);
        $this->assertStringContainsString('data-test="upload-cover-input"', $html);

        // The main fields.
        foreach ([
            'upload-audio-input',
            'upload-title',
            'upload-slug',
            'upload-artists',
            'upload-genre',
            'upload-tags',
            'upload-description',
            'upload-visibility',
        ] as $marker) {
            $this->assertStringContainsString('data-test="'.$marker.'"', $html, 'The form must render the "'.$marker.'" field.');
        }

        // The permissions switches.
        foreach ([
            'upload-downloadable',
            'upload-offline-listening',
            'upload-feedable',
            'upload-embeddable',
            'upload-api-streamable',
            'upload-commentable',
            'upload-reveal-comments',
            'upload-reveal-stats',
        ] as $marker) {
            $this->assertStringContainsString('data-test="'.$marker.'"', $html, 'The form must render the "'.$marker.'" switch.');
        }

        // The advanced details.
        foreach ([
            'upload-purchase-url',
            'upload-label-name',
            'upload-release-title',
            'upload-release-date',
            'upload-publisher',
            'upload-composer',
            'upload-isrc',
            'upload-p-line',
            'upload-contains-music-yes',
            'upload-contains-music-no',
            'upload-is-explicit',
        ] as $marker) {
            $this->assertStringContainsString('data-test="'.$marker.'"', $html, 'The form must render the "'.$marker.'" field.');
        }

        // The preview clip and the licensing.
        $this->assertStringContainsString('data-test="upload-clip-start"', $html);
        $this->assertStringContainsString('data-test="upload-clip-end"', $html);
        $this->assertStringContainsString('data-test="upload-license-all-rights-reserved"', $html);
        $this->assertStringContainsString('data-test="upload-license-cc-by"', $html);
    }

    public function test_the_form_offers_the_seeded_genre_catalogue(): void
    {
        $user = User::factory()->create();
        Genre::factory()->create(['name' => 'Ambient', 'slug' => 'ambient']);

        $html = Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->assertOk()
            ->html();

        $this->assertStringContainsString('>Ambient</option>', $html);
    }

    public function test_the_metadata_is_persisted_on_the_track(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');
        Bus::fake();

        $user = User::factory()->create();
        $genre = Genre::factory()->create(['name' => 'Jazz', 'slug' => 'jazz']);

        $component = Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('cover', $this->fakeCover())
            ->set('title', 'Blue Notes')
            ->set('artists', 'Miles Davis, John Coltrane')
            ->set('genreId', $genre->id)
            ->set('tags', 'jazz, trumpet')
            ->set('description', 'A smoky trio.')
            ->set('visibility', 'public')
            ->set('purchaseUrl', 'https://example.com/buy')
            ->set('labelName', 'Blue Note Records')
            ->set('releaseTitle', 'Kind of Blue')
            ->set('releaseDate', '1959-08-17')
            ->set('publisher', 'Legacy Records')
            ->set('composer', 'Miles Davis')
            ->set('isrc', 'USUM15900001')
            ->set('pLine', '1959 Blue Note Records')
            ->set('containsMusic', true)
            ->set('isExplicit', true)
            ->set('license', TrackLicense::CcBy->value)
            ->set('isDownloadable', true)
            ->set('offlineListening', false)
            ->set('feedable', false)
            ->set('embeddable', false)
            ->set('apiStreamable', false)
            ->set('commentable', false)
            ->set('revealComments', false)
            ->set('revealStats', false)
            ->set('clipStart', '0:30')
            ->set('clipEnd', '0:50')
            ->call('save')
            ->assertHasNoErrors();

        $track = Track::withoutGlobalScope('processed')->firstOrFail();

        $this->assertSame('Blue Notes', $track->title);
        $this->assertSame(['Miles Davis', 'John Coltrane'], $track->artistNames());
        $this->assertSame('Miles Davis', $track->displayArtist());
        $this->assertSame($genre->id, $track->primary_genre_id);
        $this->assertTrue($track->genres->contains($genre));
        $this->assertSame(['jazz', 'trumpet'], $track->tags);
        $this->assertSame('A smoky trio.', $track->description);
        $this->assertSame('https://example.com/buy', $track->purchase_url);
        $this->assertSame('Blue Note Records', $track->label_name);
        $this->assertSame('Kind of Blue', $track->release_title);
        $this->assertSame('1959-08-17', $track->release_date?->format('Y-m-d'));
        $this->assertSame('Legacy Records', $track->publisher);
        $this->assertSame('Miles Davis', $track->composer);
        $this->assertSame('USUM15900001', $track->isrc);
        $this->assertSame('1959 Blue Note Records', $track->p_line);
        $this->assertTrue($track->contains_music);
        $this->assertTrue($track->is_explicit);
        $this->assertSame(TrackLicense::CcBy, $track->trackLicense());
        $this->assertTrue($track->is_downloadable);
        $this->assertFalse($track->offline_listening);
        $this->assertFalse($track->feedable);
        $this->assertFalse($track->embeddable);
        $this->assertFalse($track->api_streamable);
        $this->assertFalse($track->commentable);
        $this->assertFalse($track->reveal_comments);
        $this->assertFalse($track->reveal_stats);
        $this->assertSame(30_000, $track->clip_start_ms);
        $this->assertSame(50_000, $track->clip_end_ms);

        // The redirect to the track page must take the SOFT
        // (wire:navigate) path: a plain redirect() from a Livewire
        // action forces a full page load, which destroys the page and
        // stops the @persist'ed global player mid-track. The artist
        // is usually LISTENING to something while they upload.
        $component->assertRedirect(route('tracks.show', [
            'persona' => $track->persona->slug,
            'track' => $track->slug,
        ]));
        $this->assertTrue(
            (bool) ($component->effects['redirectUsingNavigate'] ?? false),
            'the upload redirect must use navigate: true so the global player keeps playing across it',
        );
    }

    public function test_the_permalink_follows_the_title_until_the_artist_edits_it(): void
    {
        $user = User::factory()->create();

        $component = Livewire::actingAs($user)->test(TrackUpload::class);

        $component->set('title', 'Sunset Drive')->assertSet('slug', 'sunset-drive');

        // The artist types a slug of their own -- the title must
        // not overwrite it any more.
        $component->set('slug', 'my-own-link');
        $component->set('title', 'Sunset Drive (Remastered)');

        $this->assertSame('my-own-link', $component->get('slug'));
    }

    public function test_the_audio_filename_pre_fills_the_title_and_the_track_link(): void
    {
        $user = User::factory()->create();

        $component = Livewire::actingAs($user)->test(TrackUpload::class);

        // Picking a file fills the title from the file name (no
        // extension, underscores read as spaces) and the track link
        // follows, exactly as if the artist had typed the title.
        $component->set('audio', $this->fakeAudio('Midnight_Drive  (master).mp3'));

        $this->assertSame('Midnight Drive (master)', $component->get('title'));
        $this->assertSame('midnight-drive-master', $component->get('slug'));

        // The file name must be capped at the column length so the
        // save-time validation cannot fail on it.
        $component->set('title', '');
        $component->set('audio', $this->fakeAudio(str_repeat('long-name-', 30).'.wav'));

        $this->assertLessThanOrEqual(255, mb_strlen((string) $component->get('title')));
        $this->assertNotSame('', $component->get('title'));
    }

    public function test_the_audio_filename_never_clobbers_a_typed_title(): void
    {
        $user = User::factory()->create();

        $component = Livewire::actingAs($user)->test(TrackUpload::class);

        // The artist typed the title first -- the file is only a
        // title while the field is empty.
        $component->set('title', 'My Own Title');
        $component->set('slug', 'my-own-link');
        $component->set('audio', $this->fakeAudio('beat.wav'));

        $this->assertSame('My Own Title', $component->get('title'));
        $this->assertSame('my-own-link', $component->get('slug'));
    }

    public function test_the_title_and_the_track_link_sync_live_while_typing(): void
    {
        $user = User::factory()->create();

        // Both fields are wire:model.live with a debounce, so the
        // permalink follows the title WHILE the artist types (the
        // deferred wire:model only synced at save -- the link never
        // moved until the track was created), and a custom slug
        // reaches the server before a later title edit can overwrite
        // it (updatedTitle() reads the CURRENT slug).
        $html = Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->assertOk()
            ->html();

        $this->assertStringContainsString('wire:model.live.debounce.300ms="title"', $html);
        $this->assertStringContainsString('wire:model.live.debounce.300ms="slug"', $html);
    }

    public function test_a_taken_auto_track_link_is_uniquified_not_an_error(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');
        Bus::fake();

        $user = User::factory()->create();
        Track::factory()->create(['title' => 'Test', 'slug' => 'test']);

        // The artist only typed a title whose slug collides -- the
        // link still FOLLOWS the title, so it is uniquified like a
        // generated slug would be (the scheme counts the exact match
        // as 0, so the first suffix is -1), not held against them.
        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('title', 'Test')
            ->call('save')
            ->assertHasNoErrors();

        $track = Track::withoutGlobalScope('processed')->latest('id')->firstOrFail();
        $this->assertSame('test-1', $track->slug);
        // The original keeps its own link.
        $this->assertSame('test', Track::withoutGlobalScope('processed')->where('slug', 'test')->firstOrFail()->slug);
    }

    public function test_a_taken_custom_track_link_fails_validation_without_saving(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');
        Bus::fake();

        $user = User::factory()->create();
        Track::factory()->create(['slug' => 'test']);
        $before = Track::withoutGlobalScope('processed')->count();

        // The artist hand-typed "test" -- the link is theirs, so a
        // collision is a form error, never a silent rewrite to
        // "test-1". The check runs BEFORE the file write: the audio
        // must not land on the disk for a refused upload.
        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('title', 'Something Else')
            ->set('slug', 'test')
            ->call('save')
            ->assertHasErrors(['slug']);

        $this->assertSame($before, Track::withoutGlobalScope('processed')->count());
        Storage::disk('tracks')->assertDirectoryEmpty('audio');
    }

    public function test_a_free_custom_track_link_is_saved_verbatim(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');
        Bus::fake();

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('title', 'Something Else')
            ->set('slug', 'my-own-link')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(
            'my-own-link',
            Track::withoutGlobalScope('processed')->latest('id')->firstOrFail()->slug,
        );
    }

    public function test_a_private_track_is_stored_as_private(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');
        Bus::fake();

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('title', 'Secret Track')
            ->set('visibility', 'private')
            ->call('save')
            ->assertHasNoErrors();

        $track = Track::withoutGlobalScope('processed')->firstOrFail();

        $this->assertFalse($track->is_public);
        $this->assertNull($track->scheduled_release_at);
    }

    public function test_a_scheduled_track_stays_private_until_its_release_time(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');
        Bus::fake();

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('title', 'Future Track')
            ->set('visibility', 'scheduled')
            ->set('scheduledReleaseAt', now()->addWeek()->format('Y-m-d\TH:i'))
            ->call('save')
            ->assertHasNoErrors();

        $track = Track::withoutGlobalScope('processed')->firstOrFail();

        // A scheduled track is stored as PRIVATE so it cannot leak
        // through the `where('is_public', true)` queries.
        $this->assertFalse($track->is_public);
        $this->assertNotNull($track->scheduled_release_at);
        $this->assertTrue($track->scheduled_release_at->isFuture());
        $this->assertTrue($track->isScheduled());
    }

    public function test_a_scheduled_track_needs_a_release_time(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');
        Bus::fake();

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('title', 'Future Track')
            ->set('visibility', 'scheduled')
            ->call('save')
            ->assertHasErrors(['scheduledReleaseAt' => 'required_if']);

        $this->assertSame(0, Track::count());
    }

    public function test_the_publish_command_releases_the_due_tracks(): void
    {
        $user = User::factory()->create();

        $due = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'is_public' => false,
            'scheduled_release_at' => now()->subMinute(),
        ]);

        $notDue = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'is_public' => false,
            'scheduled_release_at' => now()->addHour(),
        ]);

        $this->artisan('tracks:publish-scheduled')->assertSuccessful();

        $this->assertTrue($due->fresh()->is_public);
        $this->assertFalse($notDue->fresh()->is_public);
    }

    public function test_the_main_artist_may_not_be_a_self_reference(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');
        Bus::fake();

        $user = User::factory()->create();

        // "Me" is what an artist types when the track is their own.
        // It ends up on the card and in the page title as the
        // artist's name, where it tells the visitor nothing.
        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('title', 'Midnight Drive')
            ->set('artists', 'Me')
            ->call('save')
            ->assertHasErrors('artists');

        $this->assertSame(0, Track::count());

        // A self-reference inside a list is refused as well.
        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('title', 'Midnight Drive')
            ->set('artists', 'Ali Hassan, myself')
            ->call('save')
            ->assertHasErrors('artists');

        $this->assertSame(0, Track::count());
    }

    public function test_a_real_artist_name_is_accepted(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');
        Bus::fake();

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('title', 'Midnight Drive')
            ->set('artists', 'Ali Hassan, Danial Ahmed')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(1, Track::withoutGlobalScope('processed')->count());
        $this->assertSame(['Ali Hassan', 'Danial Ahmed'], Track::withoutGlobalScope('processed')->firstOrFail()->artistNames());
    }

    public function test_the_buy_link_must_be_a_url(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');
        Bus::fake();

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('title', 'Bad Link')
            ->set('purchaseUrl', 'not a url')
            ->call('save')
            ->assertHasErrors(['purchaseUrl' => 'url']);

        $this->assertSame(0, Track::count());
    }

    public function test_the_isrc_must_look_like_an_isrc(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');
        Bus::fake();

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('title', 'Bad ISRC')
            ->set('isrc', 'nope')
            ->call('save')
            ->assertHasErrors(['isrc' => 'regex']);

        $this->assertSame(0, Track::count());
    }

    public function test_the_genre_must_exist(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');
        Bus::fake();

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('title', 'Bad Genre')
            ->set('genreId', 9999)
            ->call('save')
            ->assertHasErrors(['genreId' => 'exists']);

        $this->assertSame(0, Track::count());
    }

    public function test_comments_can_be_closed_on_a_track(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->commentsClosed()->create();

        $this->assertFalse($track->commentable);

        // The ACTION is the check -- a hidden composer is not an
        // authorization check.
        $this->expectException(ValidationException::class);

        (new PostComment)->post($track, 'Nice one');
    }

    public function test_the_embed_tab_is_hidden_when_the_embed_code_is_off(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create(['embeddable' => false]);

        Livewire::actingAs($user)
            ->test(ShareModal::class)
            ->call('openShare', $track->id)
            ->assertSet('embedUrl', null);

        $embeddable = Track::factory()->for(PersonaTest::personaOf($user))->create(['embeddable' => true]);

        Livewire::actingAs($user)
            ->test(ShareModal::class)
            ->call('openShare', $embeddable->id)
            ->assertSet('embedUrl', route('tracks.embed', [
                'persona' => PersonaTest::personaOf($user),
                'track' => $embeddable->slug,
            ]));
    }

    public function test_no_genre_is_allowed(): void
    {
        Storage::fake('public');
        Storage::fake('tracks');
        Bus::fake();

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TrackUpload::class)
            ->set('audio', $this->fakeAudio())
            ->set('title', 'No Genre')
            ->set('genreId', 0)
            ->call('save')
            ->assertHasNoErrors();

        $track = Track::withoutGlobalScope('processed')->firstOrFail();

        $this->assertNull($track->primary_genre_id);
    }
}
