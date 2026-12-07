<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * TEMPORARY: dumps the rendered event modal so it can be screenshotted
 * outside the browser. Deleted right after the visual check.
 */
class DumpModalHtmlTest extends TestCase
{
    use RefreshDatabase;

    public function test_dump_the_modal(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        $html = (string) $this->actingAs($user)
            ->get('/p/'.PersonaTest::personaOf($user)->slug.'/events')
            ->assertOk()
            ->getContent();

        $start = strpos($html, '<ui-modal');
        $end = strpos($html, '</ui-modal>', $start);

        $modal = substr($html, $start, $end - $start + strlen('</ui-modal>'));

        $out = dirname(__DIR__, 3).'/../'.'';
        file_put_contents(
            '/tmp/pi-kanban-1001/-home-ibrahim-paxianism/01a244d5-30db-741e-93e8-a921205a3922/scratchpad/modalcheck/modal.html',
            $modal,
        );

        $this->assertStringContainsString('data-flux-modal-overflow', $modal);
    }
}
