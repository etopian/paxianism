<?php

declare(strict_types=1);

namespace Tests\Feature\Community;

use Tests\TestCase;

/**
 * Source-file regression test for the
 * community file-loss prevention
 * pattern (added after a real incident
 * where every uploaded audio file was
 * manually emptied). The
 * `App\Livewire\Tracks\Upload` audit
 * established the pattern; this test
 * mirrors it for the community surface.
 *
 * The contract: no PHP file under
 * `app/Livewire/Communities/` may
 * contain a file-deletion call outside
 * the explicit allow-list. The
 * allow-list contains the two known
 * safe callers (the
 * `Communities\Actions\DeletePost`
 * and `Communities\Actions\ModAction`
 * actions). Any new bulk-delete path
 * must be reviewed and added to the
 * allow-list.
 *
 * The test greps every PHP file under
 * `app/Livewire/Communities/` for
 * dangerous calls and asserts the
 * allow-list is the only source of
 * matches. We only scan the
 * Communities/ subtree (not the
 * whole `app/`) because the
 * project-wide audit lives in
 * `UploadAuditTest`.
 */
class CommunityDeleteAuditTest extends TestCase
{
    /**
     * The allow-list of community
     * files that are known to call
     * file-deletion functions. Any
     * new entry must be added here
     * ONLY after a code review of
     * the new path.
     *
     * Paths are RELATIVE to the
     * `app/Livewire/Communities/`
     * directory (the base the
     * scanner walks) -- same
     * format the `relativePath()`
     * helper produces.
     *
     * @var array<int, string>
     */
    private const ALLOWED_DELETERS = [
        'Actions/DeletePost.php',
        'Actions/ModAction.php',
    ];

    public function test_no_community_code_can_bulk_delete_files(): void
    {
        $communitiesDir = realpath(__DIR__.'/../../../app/Livewire/Communities');
        $this->assertNotFalse($communitiesDir, 'Could not resolve Communities/ directory.');

        $phpFiles = $this->findPhpFiles($communitiesDir);
        $this->assertNotEmpty($phpFiles, 'No PHP files found under Communities/.');

        // The same set of patterns as the
        // project-wide UploadAuditTest,
        // scoped to file-deletion surfaces.
        $patterns = [
            '/Storage::disk\([^)]+\)->delete\(/' => 'Storage::disk()->delete call',
            '/->deleteDirectory\(/' => 'deleteDirectory call',
            '/unlink\(/' => 'unlink call',
            '/File::delete\(/' => 'File::delete call',
        ];

        $violations = [];

        foreach ($phpFiles as $file) {
            $relative = $this->relativePath($file, $communitiesDir);
            if (in_array($relative, self::ALLOWED_DELETERS, true)) {
                continue;
            }

            $contents = file_get_contents($file);
            if ($contents === false) {
                continue;
            }

            foreach ($patterns as $pattern => $label) {
                if (preg_match($pattern, $contents) === 1) {
                    $violations[] = sprintf(
                        '%s contains %s',
                        $relative,
                        $label,
                    );
                }
            }
        }

        $this->assertSame(
            [],
            $violations,
            "Found file-deletion calls outside the allow-list:\n - ".implode("\n - ", $violations),
        );
    }

    /**
     * Recursively collect every .php
     * file under the given directory.
     *
     * @return array<int, string>
     */
    private function findPhpFiles(string $dir): array
    {
        $files = [];
        $iter = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iter as $entry) {
            if ($entry->isFile() && $entry->getExtension() === 'php') {
                $files[] = $entry->getPathname();
            }
        }

        return $files;
    }

    private function relativePath(string $absolute, string $base): string
    {
        $relative = ltrim(substr($absolute, strlen($base)), '/\\');

        return str_replace('\\', '/', $relative);
    }
}
