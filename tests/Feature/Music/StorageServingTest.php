<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Verifies the storage-disk routing configuration.
 *
 * Laravel 11+ has a built-in feature where a disk with
 * `'serve' => true` registers a route at `/storage/{path}` that
 * serves files from that disk via the `ServeFile` controller. The
 * `local` disk ships with `serve => true` by default, which
 * conflicts with the `public` disk's symlink: existing files work
 * fine (the symlink serves them), but missing files hit the
 * `ServeFile` controller, look on the wrong disk, find nothing,
 * and return 403 (dev) / 404 (prod).
 *
 * We serve the public disk via `php artisan storage:link` and
 * never use the `local` disk for public content, so the route is
 * redundant and harmful. This test pins the local disk's
 * `serve` flag to false.
 */
class StorageServingTest extends TestCase
{
    public function test_local_disk_does_not_register_storage_route(): void
    {
        $routes = collect(Route::getRoutes())->map(
            fn ($route) => $route->uri(),
        )->all();

        $this->assertNotContains(
            'storage/{path}',
            $routes,
            'The `local` disk must not register a /storage/{path} route. '.
            'It shadows the public-disk symlink and returns 403 for missing files.',
        );
    }

    public function test_local_disk_serve_flag_is_disabled(): void
    {
        $this->assertFalse(
            (bool) config('filesystems.disks.local.serve'),
            '`filesystems.disks.local.serve` must be false. When true, '.
            'Laravel 11+ registers a /storage/{path} route that conflicts '.
            'with the public-disk symlink.',
        );
    }

    public function test_missing_storage_file_returns_404_not_403(): void
    {
        $this->get('/storage/this-file-does-not-exist.json')
            ->assertNotFound()
            ->assertDontSee('Forbidden', false);
    }
}
