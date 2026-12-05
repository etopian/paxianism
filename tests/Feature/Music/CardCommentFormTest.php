<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Profiles\Show as ProfileShow;
use App\Models\Comment;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

class CardCommentFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_card_comment_form_renders_for_authenticated_user(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'Test', 'is_public' => true]);

        Livewire::actingAs($viewer)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner), 'tab' => 'tracks'])
            ->assertSee('data-test="track-card-soundcloud-comment-form"', false)
            ->assertSee('data-test="track-card-soundcloud-comment-input"', false)
            ->assertSee('data-test="track-card-soundcloud-comment-submit"', false);
    }

    public function test_card_comment_form_hidden_for_guests(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'Test', 'is_public' => true]);

        $component = Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner), 'tab' => 'tracks']);

        $html = $component->html();
        $this->assertStringNotContainsString('data-test="track-card-soundcloud-comment-form"', $html);
    }

    public function test_card_comment_form_submission_creates_comment(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'title' => 'Test',
            'is_public' => true,
            'comments_count' => 0,
        ]);

        Livewire::actingAs($viewer)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner), 'tab' => 'tracks'])
            ->call('postCommentFromCard', $track->id, 'Hello from a card!');

        $this->assertDatabaseHas('comments', [
            'persona_id' => PersonaTest::personaOf($viewer)->id,
            'track_id' => $track->id,
            'body' => 'Hello from a card!',
        ]);
        $this->assertSame(1, $track->fresh()->comments_count);
    }

    public function test_card_comment_form_rejects_empty_body(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'Test', 'is_public' => true]);

        Livewire::actingAs($viewer)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner), 'tab' => 'tracks'])
            ->call('postCommentFromCard', $track->id, '')
            ->assertHasErrors(['body']);

        $this->assertDatabaseCount('comments', 0);
    }

    public function test_card_comment_form_rejects_guest_submission(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'Test', 'is_public' => true]);

        Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner), 'tab' => 'tracks'])
            ->call('postCommentFromCard', $track->id, 'Hello')
            ->assertHasErrors(['body']);

        $this->assertDatabaseCount('comments', 0);
    }

    public function test_card_comment_count_updates_in_rendered_card_after_submission(): void
    {
        // Visual contract: the comments count
        // span in the card's `sound__soundStats`
        // row updates in the SAME render after
        // a successful submission (no full page
        // reload). The component unsets
        // `tabContent` after the action so the
        // next access re-queries the paginator
        // and picks up the incremented
        // `comments_count` from the Comment
        // model's `created` event listener.
        // Without the unset, the paginator
        // would hold the OLD Track instance
        // with `comments_count = 0` and the
        // user would see the submission
        // "not work" (the count stays at 0
        // until the next full page reload).
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'title' => 'Test',
            'is_public' => true,
            'comments_count' => 0,
        ]);

        $component = Livewire::actingAs($viewer)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner), 'tab' => 'tracks']);

        // Before: count is 0.
        $beforeHtml = $component->html();
        $this->assertMatchesRegularExpression(
            '/data-test="track-card-soundcloud-comments"[^>]*>0</',
            $beforeHtml,
            'before posting a comment, the card should show a comments count of 0',
        );

        $component->call('postCommentFromCard', $track->id, 'Hello from a card!');

        // After: count is 1 in the SAME render.
        $afterHtml = $component->html();
        $this->assertMatchesRegularExpression(
            '/data-test="track-card-soundcloud-comments"[^>]*>1</',
            $afterHtml,
            'after posting a comment, the card should show a count of 1 in the same render (the tabContent computed property must be invalidated so the paginator re-queries the DB and picks up the incremented comments_count)',
        );
    }
}
