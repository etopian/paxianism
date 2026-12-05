<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Enums\UserRole;
use App\Livewire\Admin\Users as AdminUsers;
use App\Livewire\Tracks\Show;
use App\Livewire\Tracks\Upload;
use App\Models\Track;
use App\Models\User;
use App\Support\StorageQuota;
use Database\Seeders\LaratrustSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Process\Process;
use Tests\Support\AudioFixture;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The per-account audio storage limit.
 *
 * The limit is measured in seconds of audio (the sum of the
 * durations of the account's tracks). The default is three hours,
 * an administrator can change it per account from the admin panel,
 * and the upload guard refuses a recording that does not fit.
 *
 * The tests that measure a real duration need the `ffprobe` binary
 * -- they are tagged with the `RequiresFfmpeg` group and self-skip
 * when it is not on PATH.
 */
class StorageQuotaTest extends TestCase
{
    use RefreshDatabase;

    private bool $ffmpegAvailable;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(LaratrustSeeder::class);

        $binary = (string) config('media.ffmpeg.ffprobe_binary', 'ffprobe');
        $probe = Process::fromShellCommandline('command -v '.$binary);
        $probe->run();
        $this->ffmpegAvailable = $probe->isSuccessful();
    }

    private function skipUnlessFfmpeg(): void
    {
        if (! $this->ffmpegAvailable) {
            $this->markTestSkipped('ffprobe not on PATH; install ffmpeg to run the duration tests.');
        }
    }

    private function makeUserWithRole(UserRole $role): User
    {
        $user = User::factory()->create();

        $user->addRole($role->value);

        return $user->refresh();
    }

    /**
     * A real WAV file of the given length, wrapped in an
     * `UploadedFile` the Livewire upload machinery accepts.
     *
     * The fake only REPORTS a size -- the tmpfile behind it is
     * empty. A real sine wave is written into it (so `ffprobe` can
     * measure it) and the reported size is corrected, because
     * `verifyFilePersisted()` compares the stored size with the
     * reported one.
     */
    private function fakeWav(int $durationSeconds): UploadedFile
    {
        $audio = UploadedFile::fake()->create('take.wav', 20, 'audio/wav');

        AudioFixture::sineWav($audio->getRealPath(), durationSeconds: $durationSeconds);

        $audio->sizeToReport = (int) filesize($audio->getRealPath());

        return $audio;
    }

    public function test_a_new_account_gets_the_three_hour_default(): void
    {
        $user = User::factory()->create();

        $this->assertSame(10800, $user->storage_limit_seconds);
        $this->assertSame(3 * 3600, StorageQuota::DEFAULT_LIMIT_SECONDS);
    }

    public function test_the_usage_is_the_sum_of_the_track_durations(): void
    {
        $user = User::factory()->create();

        Track::factory()->for(PersonaTest::personaOf($user))->create(['duration_ms' => 60_000]);
        Track::factory()->for(PersonaTest::personaOf($user))->create(['duration_ms' => 90_000]);
        // A track that is still being processed has no duration yet.
        Track::factory()->for(PersonaTest::personaOf($user))->processing()->create();

        $quota = new StorageQuota;

        $this->assertSame(150, $quota->usedSeconds($user));
        $this->assertSame(10800 - 150, $quota->remainingSeconds($user));
    }

    public function test_the_duration_is_formatted_for_people(): void
    {
        $this->assertSame('45 sec', StorageQuota::durationLabel(45));
        $this->assertSame('10 min', StorageQuota::durationLabel(600));
        $this->assertSame('3 h', StorageQuota::durationLabel(10800));
        $this->assertSame('1 h 05 min', StorageQuota::durationLabel(3900));
    }

    public function test_a_zero_limit_means_unlimited(): void
    {
        $user = User::factory()->create(['storage_limit_seconds' => 0]);

        $quota = new StorageQuota;

        $this->assertTrue($quota->isUnlimited($user));
        $this->assertFalse($quota->exceeded($user, 999_999));
        $this->assertSame('Unlimited', $quota->limitLabel($user));
    }

    public function test_the_admin_can_change_the_limit_in_the_edit_dialog(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Admin);
        $target = $this->makeUserWithRole(UserRole::Listener);

        Livewire::actingAs($admin)
            ->test(AdminUsers::class)
            ->call('editAccount', $target->id)
            ->assertSet('editStorageLimitHours', '3')
            ->set('editStorageLimitHours', '6.5')
            ->call('saveAccount')
            ->assertHasNoErrors();

        // 6.5 hours, in seconds.
        $this->assertSame(6 * 3600 + 1800, $target->refresh()->storage_limit_seconds);
    }

    public function test_the_edit_dialog_refuses_a_nonsense_limit(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Admin);
        $target = $this->makeUserWithRole(UserRole::Listener);

        Livewire::actingAs($admin)
            ->test(AdminUsers::class)
            ->call('editAccount', $target->id)
            ->set('editStorageLimitHours', '-4')
            ->call('saveAccount')
            ->assertHasErrors(['editStorageLimitHours']);

        $this->assertSame(10800, $target->refresh()->storage_limit_seconds);
    }

    public function test_the_admin_panel_shows_the_current_usage(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Admin);
        $target = $this->makeUserWithRole(UserRole::Listener);

        Track::factory()->for(PersonaTest::personaOf($target))->create(['duration_ms' => 3_600_000]);

        Livewire::actingAs($admin)
            ->test(AdminUsers::class)
            ->call('editAccount', $target->id)
            ->assertSee('It is using 1 h.', escape: false);
    }

    public function test_the_header_dropdown_shows_the_usage_and_the_limit(): void
    {
        $user = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($user))->create(['duration_ms' => 600_000]);

        $response = $this->actingAs($user)->get(route('home'));

        $response->assertOk();
        $response->assertSee('data-test="overflow-storage"', escape: false);
        $response->assertSee('data-test="overflow-storage-usage"', escape: false);
        $response->assertSee('10 min / 3 h', escape: false);
    }

    #[Group('RequiresFfmpeg')]
    public function test_an_upload_is_refused_when_the_account_is_over_its_limit(): void
    {
        $this->skipUnlessFfmpeg();

        $user = User::factory()->create(['storage_limit_seconds' => 60]);
        Track::factory()->for(PersonaTest::personaOf($user))->create(['duration_ms' => 55_000]);

        $before = $user->tracks()->count();

        Livewire::actingAs($user)
            ->test(Upload::class)
            ->set('title', 'A take')
            ->set('audio', $this->fakeWav(30))
            ->call('save')
            ->assertHasErrors('audio');

        // The refused upload did not create a track.
        $this->assertSame($before, $user->tracks()->count());
    }

    #[Group('RequiresFfmpeg')]
    public function test_an_upload_is_allowed_when_the_account_has_room(): void
    {
        $this->skipUnlessFfmpeg();

        $user = User::factory()->create(['storage_limit_seconds' => 600]);

        Storage::fake('tracks');

        Livewire::actingAs($user)
            ->test(Upload::class)
            ->set('title', 'A take')
            ->set('audio', $this->fakeWav(30))
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(1, $user->tracks()->count());
    }

    #[Group('RequiresFfmpeg')]
    public function test_a_replacement_frees_the_room_of_the_track_it_replaces(): void
    {
        $this->skipUnlessFfmpeg();

        $artist = $this->makeUserWithRole(UserRole::Artist);
        $artist->forceFill(['storage_limit_seconds' => 60])->save();

        // The track occupies the whole allowance.
        $track = Track::factory()->for(PersonaTest::personaOf($artist))->create(['duration_ms' => 58_000]);

        Storage::fake('tracks');

        // Without the replacement the 30 second recording would not
        // fit: 58 + 30 > 60. The replaced track frees its room, so
        // the replacement is allowed.
        Livewire::actingAs($artist)
            ->test(Show::class, ['persona' => PersonaTest::personaOf($artist), 'track' => $track])
            ->set('audioFile', $this->fakeWav(30))
            ->call('replaceAudio')
            ->assertHasNoErrors();

        $this->assertNotNull($track->refresh()->audio_path);
    }
}
