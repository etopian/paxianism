<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Admin\ProcessingTracks as AdminProcessingTracks;
use App\Livewire\Library\Processing as LibraryProcessing;
use App\Livewire\Profiles\Show as ProfileShow;
use App\Livewire\Stream\Index as StreamIndex;
use App\Models\Track;
use App\Models\User;
use App\Support\AudioUrl;
use Database\Seeders\LaratrustSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The tracks that are STILL BEING PROCESSED are hidden from every
 * feed -- a track whose waveform is not ready renders an empty
 * waveform, which looks broken.
 *
 * They are not lost: the owner finds them on the "Processing" page
 * (the account menu) and an administrator sees all of them on
 * `/admin/processing`.
 */
class ProcessingTracksTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The roles and the permissions (the admin gate needs the
        // `view-admin` permission).
        $this->seed(LaratrustSeeder::class);
    }

    public function test_a_processing_track_is_hidden_from_the_stream(): void
    {
        $user = User::factory()->create();

        Track::factory()->for(PersonaTest::personaOf($user))->promoted()->create(['title' => 'Ready track']);
        Track::factory()->for(PersonaTest::personaOf($user))->promoted()->processing()->create(['title' => 'Stuck track']);

        Livewire::test(StreamIndex::class)
            ->assertSee('Ready track')
            ->assertDontSee('Stuck track');
    }

    public function test_a_processing_track_is_hidden_from_the_profile(): void
    {
        $user = User::factory()->create();

        Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Ready track']);
        Track::factory()->for(PersonaTest::personaOf($user))->processing()->create(['title' => 'Stuck track']);

        Livewire::actingAs(User::factory()->create())
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user), 'tab' => 'tracks'])
            ->assertSee('Ready track')
            ->assertDontSee('Stuck track');
    }

    public function test_a_processing_track_is_hidden_from_the_search(): void
    {
        $user = User::factory()->create();

        Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Findable track']);
        Track::factory()->for(PersonaTest::personaOf($user))->processing()->create(['title' => 'Hidden track']);

        $this->get('/search?q=Hidden')
            ->assertOk()
            ->assertDontSee('Hidden track', false);
    }

    public function test_the_owner_still_reaches_their_own_processing_track_page(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->processing()->create();

        $this->actingAs($owner)
            ->get(route('tracks.show', ['persona' => PersonaTest::personaOf($owner), 'track' => $track->slug]))
            ->assertOk()
            ->assertSee($track->title);
    }

    public function test_a_processing_track_page_is_a_404_for_everybody_else(): void
    {
        $owner = User::factory()->create();
        $visitor = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->processing()->create();

        $this->actingAs($visitor)
            ->get(route('tracks.show', ['persona' => PersonaTest::personaOf($owner), 'track' => $track->slug]))
            ->assertNotFound();

        $this->get(route('tracks.show', ['persona' => PersonaTest::personaOf($owner), 'track' => $track->slug]))
            ->assertNotFound();
    }

    public function test_a_processing_track_is_not_streamable_by_a_visitor(): void
    {
        $owner = User::factory()->create();
        $visitor = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->processing()->create([
            'audio_path' => 'audio/processing.wav',
            'mime_type' => 'audio/wav',
        ]);

        Storage::fake('tracks');
        Storage::disk('tracks')->put($track->audio_path, 'audio');

        $this->actingAs($visitor)
            ->get(AudioUrl::stream($track))
            ->assertNotFound();
    }

    public function test_the_processing_page_lists_the_users_own_processing_tracks(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $mine = Track::factory()->for(PersonaTest::personaOf($owner))->processing()->create(['title' => 'My stuck track']);
        $theirs = Track::factory()->for(PersonaTest::personaOf($other))->processing()->create(['title' => 'Their stuck track']);
        $done = Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'My ready track']);

        Livewire::actingAs($owner)
            ->test(LibraryProcessing::class)
            ->assertSee('My stuck track')
            ->assertDontSee('Their stuck track')
            ->assertDontSee('My ready track');

        $this->assertSame(
            [$mine->id],
            Livewire::actingAs($owner)->test(LibraryProcessing::class)->instance()->tracks()->pluck('id')->all(),
        );

        $this->assertNotNull($theirs);
        $this->assertNotNull($done);
    }

    public function test_the_processing_page_needs_an_account(): void
    {
        $this->get(route('library.processing'))->assertRedirect(route('login'));
    }

    public function test_the_processing_page_is_reachable_from_the_account_menu(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('data-test="overflow-processing"', false);
    }

    public function test_the_admin_page_lists_every_processing_track(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $admin->addRole('admin');

        Track::factory()->for(PersonaTest::personaOf($owner))->processing()->create(['title' => 'Stuck track']);

        Livewire::actingAs($admin)
            ->test(AdminProcessingTracks::class)
            ->assertSee('Stuck track')
            ->assertSee('data-test="admin-processing-table"', false);
    }

    public function test_the_admin_page_is_gated_by_the_admin_middleware(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('admin.processing'))
            ->assertForbidden();
    }

    public function test_the_admin_page_reports_the_failed_jobs(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $admin->addRole('admin');

        $track = Track::factory()->for(PersonaTest::personaOf($owner))->processing()->create(['title' => 'Failed track']);

        // The failed_jobs table holds the serialized job; the track
        // id is in the payload.
        DB::table('failed_jobs')->insert([
            'uuid' => 'uuid-1',
            'connection' => 'database',
            'queue' => 'default',
            'payload' => json_encode([
                'displayName' => 'App\\Jobs\\ProcessTrackAudio',
                'data' => ['commandName' => 'App\\Jobs\\ProcessTrackAudio', 'data' => ['trackId' => $track->id]],
            ]),
            'exception' => "RuntimeException: Audio file not found on disk\n#0 /app/whatever.php(12)",
            'failed_at' => now(),
        ]);

        Livewire::actingAs($admin)
            ->test(AdminProcessingTracks::class)
            ->assertSee('Failed track')
            ->assertSee('Failed')
            ->assertSee('Audio file not found on disk');
    }

    public function test_the_admin_page_reports_a_track_that_is_not_queued(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $admin->addRole('admin');

        Track::factory()->for(PersonaTest::personaOf($owner))->processing()->create(['title' => 'Stuck track']);

        // No job in the `jobs` table and no failed job: the upload
        // is stuck -- the job was never dispatched, or it was
        // pruned.
        Livewire::actingAs($admin)
            ->test(AdminProcessingTracks::class)
            ->assertSee('Stuck track')
            ->assertSee('Not queued');
    }

    public function test_the_admin_page_reports_a_track_that_is_still_in_the_queue(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $admin->addRole('admin');

        $track = Track::factory()->for(PersonaTest::personaOf($owner))->processing()->create(['title' => 'Queued track']);

        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => json_encode([
                'displayName' => 'App\\Jobs\\ProcessTrackAudio',
                'data' => ['commandName' => 'App\\Jobs\\ProcessTrackAudio', 'data' => ['trackId' => $track->id]],
            ]),
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => now(),
            'created_at' => now(),
        ]);

        Livewire::actingAs($admin)
            ->test(AdminProcessingTracks::class)
            ->assertSee('Queued track')
            ->assertSee('In the queue');
    }

    public function test_the_admin_page_says_when_the_audio_file_is_missing(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $admin->addRole('admin');

        Track::factory()->for(PersonaTest::personaOf($owner))->processing()->create([
            'title' => 'Orphan track',
            'audio_path' => 'audio/gone.wav',
        ]);

        Storage::fake('tracks');
        Storage::fake('public');

        Livewire::actingAs($admin)
            ->test(AdminProcessingTracks::class)
            ->assertSee('Orphan track')
            ->assertSee('missing');
    }
}
