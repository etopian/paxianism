<?php

declare(strict_types=1);

namespace Tests\Feature\Community;

use App\Enums\CommunityRole;
use App\Livewire\Communities\Submit as CommunitySubmit;
use App\Models\Article;
use App\Models\Community;
use App\Models\CommunityMember;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * Tests for the post-submission form. Pins
 * the contract for the form's per-kind
 * validation, the allowed-kinds filter
 * based on community settings, the
 * `allow_post_flair` toggle, and the
 * pin-track / pin-article mutual exclusion
 * (rejected at the model layer).
 */
class CommunitySubmitTest extends TestCase
{
    use RefreshDatabase;

    public function test_submit_form_renders_for_authed_subscribers(): void
    {
        $community = Community::factory()->create();
        $user = User::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id, 'user_id' => $user->id,
            'role' => CommunityRole::Member->value, 'joined_at' => now(),
        ]);
        $this->actingAs($user);

        Livewire::test(CommunitySubmit::class, ['community' => $community])
            ->assertSee('Create a post in c/'.$community->slug);
    }

    public function test_creates_a_text_post(): void
    {
        $community = Community::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(CommunitySubmit::class, ['community' => $community])
            ->set('kind', 'text')
            ->set('title', 'My first post')
            ->set('body', 'Hello world!')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('community_posts', [
            'community_id' => $community->id,
            'persona_id' => PersonaTest::personaOf($user)->id,
            'title' => 'My first post',
            'body' => 'Hello world!',
            'kind' => 'text',
        ]);
    }

    public function test_creates_a_link_post(): void
    {
        $community = Community::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(CommunitySubmit::class, ['community' => $community])
            ->set('kind', 'link')
            ->set('title', 'Interesting article')
            ->set('linkUrl', 'https://example.com/article')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('community_posts', [
            'community_id' => $community->id,
            'persona_id' => PersonaTest::personaOf($user)->id,
            'title' => 'Interesting article',
            'kind' => 'link',
            'link_url' => 'https://example.com/article',
        ]);
    }

    public function test_creates_a_post_with_a_pinned_track(): void
    {
        $community = Community::factory()->create();
        $user = User::factory()->create();
        $track = Track::factory()->create();
        $this->actingAs($user);

        Livewire::test(CommunitySubmit::class, ['community' => $community])
            ->set('kind', 'text')
            ->set('title', 'About my new track')
            ->set('body', 'Check this out')
            ->set('pinnedTrackId', $track->id)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('community_posts', [
            'community_id' => $community->id,
            'pinned_track_id' => $track->id,
        ]);
    }

    public function test_creates_a_post_with_a_pinned_article(): void
    {
        $community = Community::factory()->create();
        $user = User::factory()->create();
        $article = Article::factory()->create();
        $this->actingAs($user);

        Livewire::test(CommunitySubmit::class, ['community' => $community])
            ->set('kind', 'text')
            ->set('title', 'See this article')
            ->set('body', 'Context')
            ->set('pinnedArticleId', $article->id)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('community_posts', [
            'community_id' => $community->id,
            'pinned_article_id' => $article->id,
        ]);
    }

    public function test_rejects_post_with_both_pinned_track_and_pinned_article(): void
    {
        $community = Community::factory()->create();
        $user = User::factory()->create();
        $track = Track::factory()->create();
        $article = Article::factory()->create();
        $this->actingAs($user);

        // The model's boot hook throws a
        // LogicException when both are set.
        $this->expectException(\LogicException::class);

        Livewire::test(CommunitySubmit::class, ['community' => $community])
            ->set('kind', 'text')
            ->set('title', 'Conflict')
            ->set('body', 'Body')
            ->set('pinnedTrackId', $track->id)
            ->set('pinnedArticleId', $article->id)
            ->call('save');
    }

    public function test_text_post_requires_body(): void
    {
        $community = Community::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(CommunitySubmit::class, ['community' => $community])
            ->set('kind', 'text')
            ->set('title', 'No body')
            ->set('body', '')
            ->call('save')
            ->assertHasErrors(['body']);
    }

    public function test_link_post_requires_url(): void
    {
        $community = Community::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(CommunitySubmit::class, ['community' => $community])
            ->set('kind', 'link')
            ->set('title', 'No URL')
            ->set('linkUrl', '')
            ->call('save')
            ->assertHasErrors(['linkUrl']);
    }

    public function test_link_post_validates_url_format(): void
    {
        $community = Community::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(CommunitySubmit::class, ['community' => $community])
            ->set('kind', 'link')
            ->set('title', 'Bad URL')
            ->set('linkUrl', 'not-a-url')
            ->call('save')
            ->assertHasErrors(['linkUrl']);
    }

    public function test_disallowed_kind_is_rejected_at_submit_time(): void
    {
        $community = Community::factory()->withSettings([
            'allow_text_posts' => false,
        ])->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(CommunitySubmit::class, ['community' => $community])
            ->set('kind', 'text')
            ->set('title', 'Test')
            ->set('body', 'Body')
            ->call('save')
            ->assertHasErrors(['kind']);
    }

    public function test_flair_is_rejected_when_disabled_in_community_settings(): void
    {
        $community = Community::factory()->withSettings([
            'allow_post_flair' => false,
        ])->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(CommunitySubmit::class, ['community' => $community])
            ->set('kind', 'text')
            ->set('title', 'Test')
            ->set('body', 'Body')
            ->set('flair', 'Announcement')
            ->call('save')
            ->assertHasErrors(['flair']);
    }

    public function test_flair_is_accepted_when_enabled(): void
    {
        $community = Community::factory()->withSettings([
            'allow_post_flair' => true,
        ])->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(CommunitySubmit::class, ['community' => $community])
            ->set('kind', 'text')
            ->set('title', 'Test')
            ->set('body', 'Body')
            ->set('flair', 'Announcement')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('community_posts', [
            'community_id' => $community->id,
            'flair' => 'Announcement',
        ]);
    }
}
