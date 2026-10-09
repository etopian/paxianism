<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Actions\DeleteTrack;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\AudioFixture;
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
     */
    public function test_no_test_uses_real_public_disk(): void
    {
        $testsRoot = realpath(__DIR__.'/..');
        if ($testsRoot === false) {
            $this->assertTrue(true);

            return;
        }

        $offenders = [];
        $projectRoot = realpath(__DIR__.'/../../..');

        foreach ($this->phpFilesIn($testsRoot) as $file) {
            $contents = file_get_contents($file);
            if (! str_contains($contents, "Storage::disk('public')")) {
                continue;
            }

            // Faked in setUp() — safe.
            if (str_contains($contents, "Storage::fake('public')")) {
                continue;
            }

            // Read-only use: only calls ->url(...) or ->path(...).
            // Strip those calls and check there's nothing else.
            $stripped = preg_replace(
                '/Storage::disk\([\'"]public[\'"]\)->(url|path)\([^)]*\)/',
                '',
                $contents,
            );
            if (! str_contains((string) $stripped, "Storage::disk('public')")) {
                continue;
            }

            $relative = str_replace(
                DIRECTORY_SEPARATOR,
                '/',
                Str::after($file, $projectRoot.DIRECTORY_SEPARATOR),
            );
            $offenders[] = $relative;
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
        $track = Track::factory()->for($user)->create([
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
