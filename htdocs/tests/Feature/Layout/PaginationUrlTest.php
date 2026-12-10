<?php

declare(strict_types=1);

namespace Tests\Feature\Layout;

use App\Livewire\Profiles\Show as ProfileShow;
use App\Livewire\Stream\Index as StreamIndex;
use App\Livewire\Tags\Show as TagsShow;
use App\Models\Repost;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * EVERY paginated page has its OWN URL.
 *
 * The page number travels in the query string (`?page=N`), so a
 * page can be reloaded, bookmarked and shared -- and the browser's
 * back button walks the pages again. The page numbers in the
 * paginator are real LINKS (they carry the page in their `href`),
 * and Livewire still intercepts the click, so the list paginates IN
 * PLACE.
 */
class PaginationUrlTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_page_number_is_a_link_that_carries_the_page(): void
    {
        $uploader = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($uploader))->count(13)->create();

        $html = Livewire::actingAs($uploader)->test(StreamIndex::class)->html();

        $this->assertStringContainsString('data-test="pagination-page-2"', $html);
        $this->assertMatchesRegularExpression('/href="[^"]*page=2"/', $html);
        $this->assertStringContainsString('wire:click.prevent="gotoPage(2, \'page\')"', $html);
    }

    public function test_the_second_page_of_the_stream_has_its_own_url(): void
    {
        $uploader = User::factory()->create();
        $persona = PersonaTest::personaOf($uploader);

        // Thirteen tracks with STAMPED timestamps, so the order the
        // feed renders them in is the order they were made in (the
        // factory would create them all in the same second).
        $tracks = collect(range(0, 12))->map(fn (int $i) => Track::factory()->for($persona)->create([
            'created_at' => now()->subMinutes(13 - $i),
        ]));

        // The newest track is on the first page, the oldest on the
        // second one.
        $newest = $tracks->last();
        $oldest = $tracks->first();

        $first = $this->get('/stream');
        $first->assertOk();
        $first->assertSee($newest->title, false);
        $first->assertDontSee($oldest->title, false);

        $second = $this->get('/stream?page=2');
        $second->assertOk();
        $second->assertSee($oldest->title, false);
    }

    public function test_the_tag_page_keeps_the_tag_and_the_page_in_the_url(): void
    {
        $uploader = User::factory()->create();
        Track::factory()
            ->for(PersonaTest::personaOf($uploader))
            ->count(13)
            ->create(['tags' => ['rock']]);

        $component = Livewire::test(TagsShow::class, ['tag' => 'rock']);

        $this->assertStringContainsString('page=2', (string) $component->html());

        // The component reads the page from the query string.
        $component->set('paginators.page', 2);

        $this->assertSame(2, (int) $component->get('paginators.page'));
    }

    public function test_no_component_opts_out_of_the_url_pagination(): void
    {
        // `WithoutUrlPagination` drops the page number from the URL,
        // so a reload of the page lands on page 1 and the link cannot
        // be shared. No component may use it.
        $hits = [];

        foreach (File::allFiles(app_path('Livewire')) as $file) {
            if (str_contains((string) file_get_contents($file->getPathname()), 'WithoutUrlPagination')) {
                $hits[] = $file->getRelativePathname();
            }
        }

        $this->assertSame([], $hits, 'A component still opts out of the URL pagination.');
    }

    public function test_the_profile_keeps_its_tab_when_the_page_changes(): void
    {
        $owner = User::factory()->create();
        $ownerPersona = PersonaTest::personaOf($owner);

        $stranger = User::factory()->create();
        $strangerTracks = Track::factory()
            ->for(PersonaTest::personaOf($stranger))
            ->count(13)
            ->create();

        foreach ($strangerTracks as $track) {
            Repost::create(['persona_id' => $ownerPersona->id, 'track_id' => $track->id]);
        }

        $url = '/p/'.$ownerPersona->slug.'/reposts?page=2';

        $response = $this->get($url);
        $response->assertOk();

        // The tab is still the reposts tab (the tab lives in the URL
        // segment, the page in the query string -- they do not fight
        // each other).
        $response->assertSee('Reposts', false);

        $html = (string) Livewire::test(ProfileShow::class, ['persona' => $ownerPersona, 'tab' => 'reposts'])->html();
        $this->assertStringContainsString('data-test="pagination-page-2"', $html);
    }
}
