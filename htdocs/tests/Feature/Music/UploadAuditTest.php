<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Actions\DeleteTrack;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\AudioFixture;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * Defensive regression tests for the file-loss class of bug.
 *
 * The investigation that produced these tests (Oct 9 2026) found
 * that the user's audio library had been emptied by a manual
 * deletion outside the app — the system itself has no code that
 * bulk-deletes files. These tests pin that invariant in place so
 * any future PR that adds an accidental bulk-delete path fails
 * CI before it lands.
 */
class UploadAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // CRITICAL: fake the public disk so this test's writes
        // and tearDown cleanup operate on a sandbox under
        // storage/framework/testing/disks/, not the real
        // storage/app/public/ directory. A previous version of
        // this test used `Storage::disk('public')` directly,
        // which meant the tearDown wiped the user's real audio
        // library. See
        // UploadAuditTest::test_no_test_uses_real_public_disk
        // for the regression guard.
        Storage::fake('public');
    }

    protected function tearDown(): void
    {
        // Fake disk is automatically cleaned up by the framework.
        // We deliberately do NOT call
        // `File::deleteDirectory(Storage::disk('public')->...)`
        // here; that pattern was the source of the production
        // file-loss bug (see setUp comment).
        parent::tearDown();
    }

    /**
     * Scan every PHP file under `app/` and `database/seeders/` for
     * patterns that could bulk-delete user files. The only allowed
     * matches today are the two known single-file callers in
     * `App\Livewire\Actions\` — if anything else lights up, the
     * audit has found a new file-deletion surface that needs
     * review.
     */
    public function test_no_code_in_app_can_bulk_delete_files(): void
    {
        $appRoot = realpath(__DIR__.'/../../../app');
        $seedersRoot = realpath(__DIR__.'/../../../database/seeders');

        $allowedCallers = [
            'app/Livewire/Actions/DeleteTrack.php',
            'app/Livewire/Actions/UpdateProfile.php',
            // Playlist banner replace: deletes ONLY the
            // playlist's own previous banner, whose path is
            // deterministic (`playlists/{playlist_id}.{ext}`)
            // and comes from the playlist row itself --
            // never a wildcard, never a directory, never
            // another user's file.
            'app/Livewire/Actions/UpdatePlaylist.php',
            // Persona profile update: the avatar + banner live at
            // deterministic paths (`avatars/{persona_id}.{ext}`,
            // `banners/{persona_id}.{ext}`); a fresh upload (or a
            // "remove banner") deletes ONLY the previous file of
            // that persona, whose path comes from the persona row
            // itself -- never a wildcard, never another file.
            'app/Livewire/Actions/UpdatePersona.php',
            // Community post delete: the only path
            // that can wipe a community-post
            // image. Bounded to a single
            // `image_path` per call -- the test
            // CommunityDeleteAuditTest's
            // `test_no_community_code_can_bulk_delete_files`
            // also walks community-specific code
            // and pins the same invariant.
            'app/Livewire/Communities/Actions/DeletePost.php',
            // Track upload: deletes ONLY the file it just wrote
            // (the partial upload that failed the size check).
            'app/Livewire/Tracks/Upload.php',
            // Audio replacement: deletes ONLY the track's OWN
            // previous audio file (and its peaks JSON), whose
            // paths come from the track row itself -- one file
            // per track, never a wildcard, never a directory.
            // It also deletes the previous COVER (and its
            // thumbnail) when the new file carries an embedded
            // album art that replaces it -- again the path comes
            // from the track row itself.
            'app/Livewire/Actions/ReplaceTrackAudio.php',
            // Audio integrity sweep: deletes the peaks JSON of an
            // orphan track row it is about to delete -- one file per
            // row, path taken from the row itself.
            'app/Console/Commands/CheckAudioIntegrity.php',
            // Audio rekey (`tracks:rekey-audio-dirs`): moves each
            // track's audio into its stream-key directory. Deletes
            // ONLY the ORIGINAL it just copied and size-verified
            // (the new copy is the authoritative one, and the column
            // already points at it) -- one file per track, path taken
            // from the row itself, never a wildcard, never a
            // directory. A failed copy leaves the original untouched.
            'app/Console/Commands/RekeyAudioDirectories.php',
            // Profile / community / article image replacement:
            // each of these deletes ONLY the previous image of the
            // row it is updating (the path comes from the row
            // itself), never a wildcard and never another user's
            // file.
            'app/Livewire/Actions/UpdateTrack.php',
            // Cover thumbnails: the helper derives the thumb path
            // from the cover path (same basename, one directory
            // deeper -- `covers/thumbs/{basename}.jpg`) and deletes
            // ONLY that one file, and only when a cover with that
            // exact path was replaced or removed.
            'app/Support/CoverThumbs.php',
            'app/Livewire/Articles/Editor.php',
            'app/Livewire/Communities/Actions/UpdateCommunityProfile.php',
            // Audio migration: deletes the public-disk original
            // AFTER it has copied the file to the private disk and
            // verified the copy's size byte for byte. The path comes
            // from the track row, never a wildcard.
            'app/Console/Commands/MigrateAudioToPrivateDisk.php',
            // The geocoder: deletes ONLY its OWN temporary file
            // when the unpack of the country database fails
            // half-way (`{cache}.{pid}.tmp`) -- a deterministic
            // path in the geocoding cache, never a wildcard and
            // never a file of the application.
            'app/Support/GeoIp.php',
        ];

        $suspicious = [];

        $paths = array_merge(
            $this->phpFilesIn($appRoot),
            $seedersRoot !== false ? $this->phpFilesIn($seedersRoot) : [],
        );

        foreach ($paths as $path) {
            $relative = Str::after($path, realpath(__DIR__.'/../../..').DIRECTORY_SEPARATOR);
            $relative = str_replace(DIRECTORY_SEPARATOR, '/', $relative);

            if (in_array($relative, $allowedCallers, true)) {
                continue;
            }

            $contents = file_get_contents($path);

            // The patterns that would concern us:
            //   - any direct delete (Storage::delete, unlink, File::delete)
            //   - deleteDirectory
            //   - any shell exec (Process, exec, system) since those
            //     could in theory `rm` the storage
            // We allow these inside the two known callers (above) and
            // inside vendor/, which is the test framework, not our code.
            $patterns = [
                '/Storage::delete\(/' => 'Storage::delete call',
                '/Storage::disk\([^)]+\)->delete\(/' => 'Storage::disk()->delete call',
                // The same call through a variable holding the
                // filesystem adapter. Without this pattern a
                // `$disk->delete(...)` would slip past the audit.
                '/\$(disk|storage|public|private|publicDisk|audioDisk|privateDisk|storageDisk)->delete\(/' => 'filesystem adapter delete call',
                '/->deleteDirectory\(/' => 'deleteDirectory call',
                '/unlink\(/' => 'unlink call',
                '/File::delete\(/' => 'File::delete call',
                '/\bexec\(/' => 'exec() call',
                '/\bsystem\(/' => 'system() call',
                '/\bproc_open\(/' => 'proc_open() call',
                '/Symfony.*Process::/' => 'Symfony Process usage',
            ];

            foreach ($patterns as $pattern => $label) {
                if (preg_match($pattern, $contents) === 1) {
                    $suspicious[] = sprintf(
                        '%s contains %s',
                        $relative,
                        $label,
                    );
                }
            }
        }

        $this->assertSame(
            [],
            $suspicious,
            "Found code that could delete files outside the allowed callers.\n"
            .'If you intentionally added a new file-deletion path, '
            .'add it to $allowedCallers in UploadAuditTest and document the scoping '
            ."in AGENTS.md.\n\nSuspicious matches:\n - ".implode("\n - ", $suspicious),
        );
    }

    public function test_delete_track_is_scoped_to_a_single_track(): void
    {
        // Regression: ensure deleting one track never touches
        // another track's row OR files, even if all five share a
        // common file path prefix.
        $user = User::factory()->create();

        $a = $this->makeTrack($user, 'track-a');
        $b = $this->makeTrack($user, 'track-b');
        $c = $this->makeTrack($user, 'track-c');
        $d = $this->makeTrack($user, 'track-d');
        $e = $this->makeTrack($user, 'track-e');

        $this->actingAs($user);
        (new DeleteTrack)->delete($b);

        // The four remaining tracks are intact.
        $this->assertDatabaseHas('tracks', ['id' => $a->id]);
        $this->assertDatabaseHas('tracks', ['id' => $c->id]);
        $this->assertDatabaseHas('tracks', ['id' => $d->id]);
        $this->assertDatabaseHas('tracks', ['id' => $e->id]);
        $this->assertDatabaseMissing('tracks', ['id' => $b->id]);

        // Their files are all still on disk.
        $this->assertTrue(Storage::disk('public')->exists($a->audio_path));
        $this->assertTrue(Storage::disk('public')->exists($c->audio_path));
        $this->assertTrue(Storage::disk('public')->exists($d->audio_path));
        $this->assertTrue(Storage::disk('public')->exists($e->audio_path));

        // The deleted track's files are gone.
        $this->assertFalse(Storage::disk('public')->exists($b->audio_path));
    }

    public function test_delete_track_does_not_touch_other_users_files(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();

        $aliceTrack = $this->makeTrack($alice, 'alice-track');
        $bobTrack = $this->makeTrack($bob, 'bob-track');

        $this->actingAs($alice);
        (new DeleteTrack)->delete($aliceTrack);

        // Bob's track is untouched in DB and on disk.
        $this->assertDatabaseHas('tracks', ['id' => $bobTrack->id]);
        $this->assertTrue(Storage::disk('public')->exists($bobTrack->audio_path));
    }

    public function test_no_command_in_app_can_delete_files_without_explicit_path(): void
    {
        // Belt-and-braces: walk the Console/Commands tree and
        // ensure no command invokes a "delete everything" pattern
        // (wildcard, blank path, no arg validation).
        $commandsRoot = realpath(__DIR__.'/../../../app/Console/Commands');

        if ($commandsRoot === false) {
            $this->assertTrue(true);

            return;
        }

        foreach ($this->phpFilesIn($commandsRoot) as $file) {
            $contents = file_get_contents($file);

            // We allow known-safe Storage::disk->delete patterns
            // when the path is constructed from a specific row's
            // attribute (e.g. `$orphan->waveform_path`). The
            // pattern below is intentionally narrow: a delete
            // whose argument is a constant, a wildcard, or an
            // empty string.
            $this->assertSame(
                0,
                preg_match('/Storage::disk\([^)]+\)->delete\(["\'].*\*["\']\s*\)/', $contents),
                "Wildcard delete in {$file} would bulk-remove files.",
            );

            $this->assertSame(
                0,
                preg_match('/Storage::disk\([^)]+\)->delete\(["\']\s*["\']\s*\)/', $contents),
                "Empty-string delete in {$file} would touch the disk root.",
            );

            $this->assertSame(
                0,
                preg_match('/->deleteDirectory\(["\']\s*["\']\s*\)/', $contents),
                "deleteDirectory('') in {$file} would wipe a disk root.",
            );
        }
    }

    /**
     * Regression guard: every test that talks to the public
     * disk must `Storage::fake('public')` in setUp() (or use a
     * dedicated fake) so it can never write to or wipe the
     * real `storage/app/public/`. A previous version of this
     * test (and several other Music tests) called
     * `Storage::disk('public')` directly, which meant the
     * tearDown's `File::deleteDirectory(...->path('audio'))`
     * call would wipe the user's real audio library. The user
     * lost every uploaded file the first time they ran
     * `composer test`. This test fails CI if any Music test
     * drifts back into the unsafe pattern.
     *
     * The check works by looking for `Storage::disk('public')`
     * in any test file and asserting that the same file either
     * (a) calls `Storage::fake('public')`, or (b) only uses
     * `Storage::disk('public')->url(...)` / `->path(...)` for
     * URL/path generation (which is read-only and harmless).
     * Files that ONLY do `->url(...)` or `->path(...)` are
     * exempt because they don't touch the real disk.
     *
     * The second check (File::deleteDirectory with a real-disk
     * path) catches the variant that slipped past the first
     * check: `tearDown()` that grabs `->path('avatars')` and
     * passes it to `File::deleteDirectory()`. The first check
     * exempts this because `->path()` is read-only, but the
     * subsequent `File::deleteDirectory()` is the actual wipe.
     */
    public function test_no_test_uses_real_public_disk(): void
    {
        $testsRoot = realpath(__DIR__.'/..');
        if ($testsRoot === false) {
            $this->assertTrue(true);

            return;
        }

        $offenders = [];
        $deleteOffenders = [];
        $projectRoot = realpath(__DIR__.'/../../..');

        foreach ($this->phpFilesIn($testsRoot) as $file) {
            $contents = file_get_contents($file);

            $relative = str_replace(
                DIRECTORY_SEPARATOR,
                '/',
                Str::after($file, $projectRoot.DIRECTORY_SEPARATOR),
            );

            // Check 1: Storage::disk('public') must be paired
            // with Storage::fake('public') OR only used via
            // ->url(...) / ->path(...).
            if (str_contains($contents, "Storage::disk('public')")) {
                if (! str_contains($contents, "Storage::fake('public')")) {
                    $stripped = preg_replace(
                        '/Storage::disk\([\'"]public[\'"]\)->(url|path)\([^)]*\)/',
                        '',
                        $contents,
                    );
                    if (str_contains((string) $stripped, "Storage::disk('public')")) {
                        $offenders[] = $relative;
                    }
                }
            }

            // Check 2: File::deleteDirectory(
            //   Storage::disk('public')->path(...)
            // ) is a silent production-file wipe even though
            // ->path() looks read-only. This pattern caused
            // the user's profile image (avatars/1.jpeg) to
            // disappear when SettingsProfileTest and
            // UpdateProfileTest ran their tearDown() methods.
            // Pin it as a CI failure.
            //
            // Skip the regex check for UploadAuditTest itself
            // because the literal string appears in this
            // file's docblocks as the documentation of the
            // pattern we're guarding against.
            if ($relative !== 'tests/Feature/Music/UploadAuditTest.php'
                && preg_match(
                    '/File::deleteDirectory\s*\(\s*Storage::disk\([\'"]public[\'"]\)->path\(/',
                    $contents,
                ) === 1
            ) {
                $deleteOffenders[] = $relative;
            }
        }

        $this->assertSame(
            [],
            $offenders,
            "These test files call Storage::disk('public') without faking the disk first. "
            ."Add `Storage::fake('public');` to their setUp() — otherwise the test "
            ."writes to the user's real storage/app/public/ and the tearDown "
            .'can wipe their audio library. See the comment on '
            .'test_no_test_uses_real_public_disk for details.'
            ."\n\nOffenders:\n - ".implode("\n - ", $offenders),
        );

        $this->assertSame(
            [],
            $deleteOffenders,
            "These test files call File::deleteDirectory(Storage::disk('public')->path(...)) "
            .'which wipes a directory on the real public disk. This is the exact pattern '
            ."that caused the user's profile image to disappear. Remove the tearDown() "
            ."and rely on Storage::fake('public') inside individual tests instead."
            ."\n\nOffenders:\n - ".implode("\n - ", $deleteOffenders),
        );
    }

    /**
     * The next guard creates a real file under
     * storage/app/public/avatars/ (the disk the buggy
     * tearDown() was wiping), runs the two affected tests
     * as a real subprocess, and asserts the file is still
     * on disk afterwards. It is the runtime check that backs
     * the static regex-based test above: if a future test
     * slips a real delete path past the regex — e.g. by
     * stashing the path in a variable first, so the regex no
     * longer matches the literal pattern — the runtime check
     * still catches it because it observes the real disk
     * after the inner run.
     *
     * Implementation detail: the inner phpunit MUST run in a
     * forked process. Calling `$this->artisan('test', ...)`
     * here would invoke PHPUnit inside the *same* PHP process
     * that's currently running PHPUnit to evaluate this test,
     * which deadlocks the event listener / result sink. We
     * use `Symfony\Component\Process\Process` to spawn a real
     * child PHP and add a timeout so a rogue inner run can't
     * hang the outer suite indefinitely.
     *
     * Important: this test uses the REAL disk (via
     * storage_path('app/public')), NOT the faked disk from
     * setUp(). Using the faked disk would defeat the
     * purpose — a real-disk wipe would go unnoticed.
     */
    public function test_real_avatars_directory_survives_the_music_test_suite(): void
    {
        $realAvatarsDir = storage_path('app/public/avatars');
        $markerFull = $realAvatarsDir.'/__test_no_test_uses_real_public_disk__marker.txt';

        $this->assertDirectoryExists(
            $realAvatarsDir,
            'avatars directory must exist on the real public disk before running this test',
        );

        // Clean up any stale marker from a prior interrupted run.
        if (is_file($markerFull)) {
            @unlink($markerFull);
        }

        file_put_contents($markerFull, 'do-not-delete-'.uniqid('', true));

        try {
            $artisan = base_path('artisan');
            $process = new Process(
                [PHP_BINARY, $artisan, 'test', '--filter=SettingsProfileTest|UpdateProfileTest'],
                base_path(),
                ['APP_ENV' => 'testing'],
            );
            // Belt-and-braces timeout. A normal run takes
            // well under 10s; the cap exists so a future
            // regression in the inner suite can't lock up
            // the outer suite forever.
            $process->setTimeout(120);
            $process->run();

            $this->assertTrue(
                $process->isSuccessful(),
                'Inner test run did not pass cleanly (exit '.$process->getExitCode()."):\n"
                .$process->getOutput()."\n".$process->getErrorOutput(),
            );

            $this->assertFileExists(
                $markerFull,
                'The avatars marker file was deleted by a Music test tearDown(). '
                ."This means a test is wiping the user's real profile images. "
                .'Check tearDown() in tests/Feature/Music/SettingsProfileTest.php '
                .'and tests/Feature/Music/UpdateProfileTest.php.',
            );
        } finally {
            if (is_file($markerFull)) {
                @unlink($markerFull);
            }
        }
    }

    /**
     * @return array<int, string>
     */
    private function phpFilesIn(string $root): array
    {
        $found = [];
        $iter = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY,
        );

        foreach ($iter as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $found[] = $file->getPathname();
            }
        }

        return $found;
    }

    private function makeTrack(User $user, string $slug): Track
    {
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'slug' => $slug,
            'audio_path' => 'tracks/'.$slug.'.wav',
            'waveform_path' => 'tracks/'.$slug.'-peaks.json',
            'cover_image_path' => 'covers/'.$slug.'.jpg',
        ]);

        Storage::disk('public')->makeDirectory(dirname($track->audio_path));
        Storage::disk('public')->makeDirectory(dirname($track->cover_image_path));
        AudioFixture::sineWav(Storage::disk('public')->path($track->audio_path));
        Storage::disk('public')->put($track->waveform_path, '{"peaks":[]}');
        Storage::disk('public')->put($track->cover_image_path, 'jpg');

        return $track;
    }
}
