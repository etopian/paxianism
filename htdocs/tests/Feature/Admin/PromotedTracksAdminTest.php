<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Livewire\Admin\Actions\ReorderPromotedTracks;
use App\Livewire\Admin\PromotedTracks as AdminPromotedTracks;
use App\Livewire\Home\Index as HomeIndex;
use App\Models\Track;
use App\Models\User;
use Database\Seeders\LaratrustSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The "front page tracks" page of the admin panel: the curated
 * list of promoted tracks and the order they are shown in.
 */
class PromotedTracksAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The roles and the permissions.
        $this->seed(LaratrustSeeder::class);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->addRole(UserRole::Admin->value);

        return $user->refresh();
    }

    public function test_the_page_lists_the_promoted_tracks(): void
    {
        $admin = $this->admin();
        $uploader = User::factory()->create();
        $persona = PersonaTest::personaOf($uploader);

        Track::factory()->for($persona)->promoted()->create(['title' => 'Featured one', 'promoted_position' => 1]);
        Track::factory()->for($persona)->create(['title' => 'Ordinary one']);

        $html = (string) Livewire::actingAs($admin)
            ->test(AdminPromotedTracks::class)
            ->assertOk()
            ->html();

        $this->assertStringContainsString('data-test="admin-promoted-list"', $html);
        $this->assertStringContainsString('Featured one', $html);

        // The track that is NOT promoted is not in the list -- it
        // is a CANDIDATE (the block below the list).
        $this->assertStringContainsString('data-test="admin-promoted-candidate"', $html);
    }

    public function test_the_new_order_is_persisted(): void
    {
        $admin = $this->admin();
        $uploader = User::factory()->create();
        $persona = PersonaTest::personaOf($uploader);

        $first = Track::factory()->for($persona)->promoted()->create(['promoted_position' => 1]);
        $second = Track::factory()->for($persona)->promoted()->create(['promoted_position' => 2]);

        Livewire::actingAs($admin)
            ->test(AdminPromotedTracks::class)
            ->call('reorder', [$second->id, $first->id]);

        $this->assertSame(1, (int) $second->refresh()->promoted_position);
        $this->assertSame(2, (int) $first->refresh()->promoted_position);
    }

    /**
     * A promoted track that is still being PROCESSING keeps its
     * place in the order.
     *
     * The admin page drops the global scopes (a track that is
     * still being processed is on the list), so the reordering has
     * to drop them too. With the scopes in place such a track
     * would keep its old position and jump around the list on
     * every reordering.
     */
    public function test_a_processing_track_keeps_its_place_in_the_new_order(): void
    {
        $admin = $this->admin();
        $uploader = User::factory()->create();
        $persona = PersonaTest::personaOf($uploader);

        $first = Track::factory()->for($persona)->promoted()->create(['promoted_position' => 1]);
        $processing = Track::factory()->for($persona)->promoted()->processing()->create(['promoted_position' => 2]);
        $second = Track::factory()->for($persona)->promoted()->create(['promoted_position' => 3]);

        Livewire::actingAs($admin)
            ->test(AdminPromotedTracks::class)
            ->call('reorder', [$second->id, $processing->id, $first->id]);

        $this->assertSame(1, (int) $second->refresh()->promoted_position);
        $this->assertSame(2, (int) $processing->refresh()->promoted_position);
        $this->assertSame(3, (int) $first->refresh()->promoted_position);
    }

    public function test_a_track_can_be_moved_up_and_down(): void
    {
        // The fallback for the touch screens, where the native
        // HTML5 drag and drop does not work.
        $admin = $this->admin();
        $uploader = User::factory()->create();
        $persona = PersonaTest::personaOf($uploader);

        $first = Track::factory()->for($persona)->promoted()->create(['promoted_position' => 1]);
        $second = Track::factory()->for($persona)->promoted()->create(['promoted_position' => 2]);

        Livewire::actingAs($admin)
            ->test(AdminPromotedTracks::class)
            ->call('moveDown', $first->id);

        $this->assertSame(2, (int) $first->refresh()->promoted_position);
        $this->assertSame(1, (int) $second->refresh()->promoted_position);

        Livewire::actingAs($admin)
            ->test(AdminPromotedTracks::class)
            ->call('moveUp', $first->id);

        $this->assertSame(1, (int) $first->refresh()->promoted_position);
        $this->assertSame(2, (int) $second->refresh()->promoted_position);
    }

    public function test_a_track_can_be_promoted_and_taken_off_the_list(): void
    {
        $admin = $this->admin();
        $uploader = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($uploader))->create();

        Livewire::actingAs($admin)
            ->test(AdminPromotedTracks::class)
            ->call('promote', $track->id);

        $this->assertTrue($track->refresh()->is_promoted);
        $this->assertNotNull($track->refresh()->promoted_position);

        Livewire::actingAs($admin)
            ->test(AdminPromotedTracks::class)
            ->call('unpromote', $track->id);

        $this->assertFalse($track->refresh()->is_promoted);
        $this->assertNull($track->refresh()->promoted_position);
    }

    public function test_a_user_without_the_permission_cannot_reorder_the_list(): void
    {
        $listener = User::factory()->create();
        $listener->addRole(UserRole::Listener->value);

        $uploader = User::factory()->create();
        $persona = PersonaTest::personaOf($uploader);

        $first = Track::factory()->for($persona)->promoted()->create(['promoted_position' => 1]);
        $second = Track::factory()->for($persona)->promoted()->create(['promoted_position' => 2]);

        // A hand-crafted call: the page is not reachable for a
        // listener (the component aborts in its mount), but the
        // ACTION must refuse the change anyway -- so it is called
        // directly.
        $this->expectException(AuthorizationException::class);

        try {
            (new ReorderPromotedTracks)->reorder($listener->refresh(), [$second->id, $first->id]);
        } finally {
            $this->assertSame(1, (int) $first->refresh()->promoted_position);
            $this->assertSame(2, (int) $second->refresh()->promoted_position);
        }
    }

    public function test_the_admin_panel_carries_the_menu_entry(): void
    {
        $nav = (string) file_get_contents(resource_path('views/layouts/admin.blade.php'));

        $this->assertStringContainsString("route('admin.promoted')", $nav);
        $this->assertStringContainsString('data-test="admin-nav-promoted"', $nav);
    }

    public function test_the_front_page_shows_the_promoted_tracks_in_the_administrators_order(): void
    {
        $admin = $this->admin();
        $uploader = User::factory()->create();
        $persona = PersonaTest::personaOf($uploader);

        $first = Track::factory()->for($persona)->promoted()->create(['promoted_position' => 1]);
        $second = Track::factory()->for($persona)->promoted()->create(['promoted_position' => 2]);

        Livewire::actingAs($admin)
            ->test(AdminPromotedTracks::class)
            ->call('reorder', [$second->id, $first->id]);

        $component = Livewire::test(HomeIndex::class);

        $trackIds = collect($component->viewData('tracks')->items())
            ->map(fn (Track $t): int => $t->id)
            ->all();

        $this->assertSame([$second->id, $first->id], $trackIds);
    }
}
