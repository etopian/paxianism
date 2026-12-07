<?php

declare(strict_types=1);

namespace Tests\Feature\Seeding;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/**
 * The guard of `DatabaseSeeder`.
 *
 * Two rules are pinned here:
 *
 * - a production database never receives the DEMO data;
 * - a run writes `htdocs/.seeded` and every later run refuses
 *   until that file is deleted by hand.
 */
class DatabaseSeederGuardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->removeMarker();
    }

    protected function tearDown(): void
    {
        $this->removeMarker();

        parent::tearDown();
    }

    public function test_the_seeder_writes_the_marker_file_in_the_application_root(): void
    {
        $this->runSeeder();

        $this->assertFileExists(base_path('.seeded'));
        $this->assertFileDoesNotExist(public_path('.seeded'));
    }

    public function test_the_seeder_refuses_to_run_while_the_marker_file_exists(): void
    {
        $this->runSeeder();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Delete that file to seed again');

        $this->runSeeder();
    }

    public function test_the_seeder_runs_again_once_the_marker_file_is_deleted(): void
    {
        $this->runSeeder();
        unlink(base_path('.seeded'));

        $this->runSeeder();

        $this->assertFileExists(base_path('.seeded'));
    }

    public function test_the_demo_data_is_seeded_outside_production(): void
    {
        $this->runSeeder();

        $this->assertDatabaseHas('users', ['email' => 'test@example.com']);
    }

    public function test_the_demo_data_is_not_seeded_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->runSeeder();

        $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
        // The catalogue data is part of the application, not demo data.
        $this->assertDatabaseCount('genres', 44);
        // ... and so is the platform's own super admin account.
        $this->assertDatabaseHas('users', ['email' => SuperAdminSeeder::EMAIL]);
        $this->assertSame(1, User::query()->count());
    }

    public function test_the_super_admin_account_is_not_seeded_outside_production(): void
    {
        $this->runSeeder();

        $this->assertDatabaseMissing('users', ['email' => SuperAdminSeeder::EMAIL]);
    }

    /**
     * Run the seeder the way `php artisan db:seed` does, without the
     * console kernel (so a thrown exception reaches the test).
     */
    private function runSeeder(): void
    {
        $seeder = new DatabaseSeeder;
        $seeder->setContainer($this->app);
        $seeder->run();
    }

    private function removeMarker(): void
    {
        $path = base_path(DatabaseSeeder::SEEDED_MARKER);

        if (file_exists($path)) {
            unlink($path);
        }
    }
}
