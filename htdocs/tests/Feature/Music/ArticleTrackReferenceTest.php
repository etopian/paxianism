<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Articles\Editor;
use App\Livewire\Tracks\Show as TracksShow;
use App\Models\Article;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * An article can be written about ANY track on the site.
 *
 * The pinned track is a REFERENCE, not a possession: an article is
 * a piece of writing ABOUT a song, so anybody may write about any
 * track. The only rule is that the writer may SEE the track -- a
 * private track of somebody else would leak its title.
 */
class ArticleTrackReferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_picker_offers_the_public_tracks_of_the_whole_site(): void
    {
        $user = PersonaTest::actAs(User::factory()->create());

        $mine = Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'My own track']);
        $theirs = Track::factory()->for(PersonaTest::personaOf(User::factory()->create()))->create(['title' => 'Somebody else track']);

        $html = (string) Livewire::actingAs($user)
            ->test(Editor::class)
            ->html();

        $this->assertStringContainsString('My own track', $html);
        $this->assertStringContainsString('Somebody else track', $html);
        $this->assertStringContainsString('data-test="article-editor-track-search"', $html);
    }

    public function test_the_picker_never_offers_a_private_track(): void
    {
        $user = PersonaTest::actAs(User::factory()->create());
        $other = User::factory()->create();

        Track::factory()
            ->for(PersonaTest::personaOf($other))
            ->create(['title' => 'Secret track', 'is_public' => false]);

        $html = (string) Livewire::actingAs($user)
            ->test(Editor::class)
            ->html();

        $this->assertStringNotContainsString('Secret track', $html);
    }

    public function test_the_picker_can_be_searched(): void
    {
        $user = PersonaTest::actAs(User::factory()->create());

        Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Sunset run']);
        Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Late night']);

        $html = (string) Livewire::actingAs($user)
            ->test(Editor::class)
            ->set('trackSearch', 'Sunset')
            ->html();

        $this->assertStringContainsString('Sunset run', $html);
        $this->assertStringNotContainsString('Late night', $html);
    }

    public function test_a_track_is_pinned_and_unpinned(): void
    {
        $user = PersonaTest::actAs(User::factory()->create());
        $other = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($other))->create(['is_public' => true]);

        Livewire::actingAs($user)
            ->test(Editor::class)
            ->call('pinTrack', $track->id)
            ->assertSet('trackId', $track->id)
            ->call('clearTrack')
            ->assertSet('trackId', null);
    }

    public function test_a_private_track_of_somebody_else_cannot_be_pinned(): void
    {
        $user = PersonaTest::actAs(User::factory()->create());
        $other = User::factory()->create();
        $private = Track::factory()
            ->for(PersonaTest::personaOf($other))
            ->create(['is_public' => false]);

        Livewire::actingAs($user)
            ->test(Editor::class)
            ->call('pinTrack', $private->id)
            ->assertHasErrors('trackId')
            ->assertSet('trackId', null);
    }

    public function test_an_article_about_somebody_elses_track_is_saved(): void
    {
        $user = PersonaTest::actAs(User::factory()->create());
        $other = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($other))->create(['is_public' => true]);

        Livewire::actingAs($user)
            ->test(Editor::class)
            ->set('title', 'About that song')
            ->set('bodyMarkdown', 'A few words about it.')
            ->call('pinTrack', $track->id)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $article = Article::query()->where('title', 'About that song')->firstOrFail();

        $this->assertSame($track->id, (int) $article->track_id);
    }

    public function test_an_article_about_a_private_track_is_refused(): void
    {
        $user = PersonaTest::actAs(User::factory()->create());
        $other = User::factory()->create();
        $private = Track::factory()
            ->for(PersonaTest::personaOf($other))
            ->create(['is_public' => false]);

        Livewire::actingAs($user)
            ->test(Editor::class)
            ->set('title', 'About that secret')
            ->set('trackId', $private->id)
            ->call('save')
            ->assertHasErrors('trackId');

        $this->assertSame(0, Article::query()->count());
    }

    public function test_the_track_page_offers_to_write_an_article_about_the_track(): void
    {
        $user = PersonaTest::actAs(User::factory()->create());
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create(['is_public' => true]);

        $html = (string) Livewire::actingAs($user)
            ->test(TracksShow::class, ['persona' => $track->persona, 'track' => $track])
            ->html();

        $this->assertStringContainsString('data-test="track-sidebar-write-article"', $html);
        $this->assertStringContainsString(
            route('articles.create', ['track' => $track->id]),
            $html,
        );
    }
}
