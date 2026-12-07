<?php

declare(strict_types=1);

namespace Tests\Feature\Community;

use App\Enums\CommunityPostKind;
use App\Models\Article;
use App\Models\CommunityComment;
use App\Models\CommunityPost;
use App\Models\CommunityPostVote;
use App\Models\Track;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * Tests for the CommunityPost model: counter
 * caches (score, upvotes_count, downvotes_count,
 * comments_count, last_activity_at), the kind /
 * pin helpers, the soft-delete via removed_at,
 * the route key, and the feed scope.
 *
 * Counter-cache invariants are the core
 * contract here -- a regression in the
 * CommunityPostVote or CommunityComment boot
 * hooks would silently break the feed sort
 * orders, so the tests pin every (event,
 * effect) pair.
 */
class CommunityPostModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_upvote_increments_score_and_upvotes_count(): void
    {
        $post = CommunityPost::factory()->create();

        CommunityPostVote::create([
            'post_id' => $post->id, 'persona_id' => PersonaTest::personaOf(User::factory()->create())->id, 'value' => 1,
        ]);

        $fresh = $post->fresh();
        $this->assertSame(1, $fresh->score);
        $this->assertSame(1, $fresh->upvotes_count);
        $this->assertSame(0, $fresh->downvotes_count);
    }

    public function test_downvote_decrements_score_and_increments_downvotes_count(): void
    {
        $post = CommunityPost::factory()->create();

        CommunityPostVote::create([
            'post_id' => $post->id, 'persona_id' => PersonaTest::personaOf(User::factory()->create())->id, 'value' => -1,
        ]);

        $fresh = $post->fresh();
        $this->assertSame(-1, $fresh->score);
        $this->assertSame(0, $fresh->upvotes_count);
        $this->assertSame(1, $fresh->downvotes_count);
    }

    public function test_vote_toggle_swaps_score_and_both_count_columns(): void
    {
        $post = CommunityPost::factory()->create();
        $user = User::factory()->create();

        $vote = CommunityPostVote::create([
            'post_id' => $post->id, 'persona_id' => PersonaTest::personaOf($user)->id, 'value' => 1,
        ]);
        $this->assertSame(1, $post->fresh()->score);

        // Toggle from +1 to -1: net change of -2 in score,
        // upvotes_count drops to 0, downvotes_count goes to 1.
        $vote->update(['value' => -1]);

        $fresh = $post->fresh();
        $this->assertSame(-1, $fresh->score);
        $this->assertSame(0, $fresh->upvotes_count);
        $this->assertSame(1, $fresh->downvotes_count);
    }

    public function test_vote_deletion_reverses_the_counters(): void
    {
        $post = CommunityPost::factory()->create();
        $user = User::factory()->create();
        $vote = CommunityPostVote::create([
            'post_id' => $post->id, 'persona_id' => PersonaTest::personaOf($user)->id, 'value' => 1,
        ]);
        $this->assertSame(1, $post->fresh()->score);

        $vote->delete();

        $fresh = $post->fresh();
        $this->assertSame(0, $fresh->score);
        $this->assertSame(0, $fresh->upvotes_count);
        $this->assertSame(0, $fresh->downvotes_count);
    }

    public function test_unique_constraint_prevents_duplicate_vote_per_user(): void
    {
        $post = CommunityPost::factory()->create();
        $user = User::factory()->create();

        CommunityPostVote::create([
            'post_id' => $post->id, 'persona_id' => PersonaTest::personaOf($user)->id, 'value' => 1,
        ]);

        $this->expectException(QueryException::class);

        CommunityPostVote::create([
            'post_id' => $post->id, 'persona_id' => PersonaTest::personaOf($user)->id, 'value' => -1,
        ]);
    }

    public function test_post_can_pin_a_track_or_an_article_but_not_both(): void
    {
        $post = CommunityPost::factory()->create();
        $track = Track::factory()->create();
        $article = Article::factory()->create();

        // Pinning a track is fine.
        $post->update(['pinned_track_id' => $track->id]);
        $this->assertSame($track->id, $post->fresh()->pinned_track_id);

        // Pinning a track AND an article simultaneously is
        // rejected at the model layer with a LogicException.
        $this->expectException(\LogicException::class);
        $post->update(['pinned_article_id' => $article->id]);
    }

    public function test_pinned_item_returns_the_pinned_track(): void
    {
        $post = CommunityPost::factory()->create();
        $track = Track::factory()->create();
        $post->update(['pinned_track_id' => $track->id]);

        $item = $post->fresh()->pinnedItem();
        $this->assertNotNull($item);
        $this->assertSame($track->id, $item->id);
        $this->assertInstanceOf(Track::class, $item);
    }

    public function test_pinned_item_returns_the_pinned_article_when_no_track(): void
    {
        $post = CommunityPost::factory()->create();
        $article = Article::factory()->create();
        $post->update(['pinned_article_id' => $article->id]);

        $item = $post->fresh()->pinnedItem();
        $this->assertNotNull($item);
        $this->assertSame($article->id, $item->id);
        $this->assertInstanceOf(Article::class, $item);
    }

    public function test_pinned_item_returns_null_when_nothing_pinned(): void
    {
        $post = CommunityPost::factory()->create();

        $this->assertNull($post->pinnedItem());
    }

    public function test_is_removed_returns_true_when_removed_at_is_set(): void
    {
        $post = CommunityPost::factory()->create();
        $this->assertFalse($post->isRemoved());

        $post->update(['removed_at' => now()]);
        $this->assertTrue($post->fresh()->isRemoved());
    }

    public function test_visible_scope_excludes_removed_posts(): void
    {
        $visible = CommunityPost::factory()->create();
        $removed = CommunityPost::factory()->removed()->create();

        $ids = CommunityPost::visible()->pluck('id');
        $this->assertContains($visible->id, $ids);
        $this->assertNotContains($removed->id, $ids);
    }

    public function test_for_feed_scope_orders_pinned_first_then_by_score(): void
    {
        $pinned = CommunityPost::factory()->pinned()->create(['score' => 1]);
        $high = CommunityPost::factory()->create(['score' => 100]);
        $low = CommunityPost::factory()->create(['score' => 1]);

        $ids = CommunityPost::forFeed()->pluck('id')->all();
        $this->assertSame($pinned->id, $ids[0]);
        // After the pinned post, the highest score comes first.
        $this->assertSame($high->id, $ids[1]);
        $this->assertSame($low->id, $ids[2]);
    }

    public function test_user_vote_returns_the_users_value(): void
    {
        $post = CommunityPost::factory()->create();
        $upvoter = User::factory()->create();
        $downvoter = User::factory()->create();
        $stranger = User::factory()->create();

        CommunityPostVote::create(['post_id' => $post->id, 'persona_id' => PersonaTest::personaOf($upvoter)->id, 'value' => 1]);
        CommunityPostVote::create(['post_id' => $post->id, 'persona_id' => PersonaTest::personaOf($downvoter)->id, 'value' => -1]);

        $this->assertSame(1, $post->fresh()->personaVote(PersonaTest::personaOf($upvoter)));
        $this->assertSame(-1, $post->fresh()->personaVote(PersonaTest::personaOf($downvoter)));
        $this->assertNull($post->fresh()->personaVote(PersonaTest::personaOf($stranger)));
        $this->assertNull($post->personaVote(null));
    }

    public function test_kind_attribute_is_cast_to_community_post_kind(): void
    {
        $post = CommunityPost::factory()->text()->create();

        $this->assertInstanceOf(CommunityPostKind::class, $post->kind);
        $this->assertSame(CommunityPostKind::Text, $post->kind);
    }

    public function test_is_editable_by_author_within_15_minutes(): void
    {
        $post = CommunityPost::factory()->create([
            'created_at' => now()->subMinutes(5),
        ]);
        $this->assertTrue($post->fresh()->isEditableByAuthor());
    }

    public function test_is_not_editable_by_author_after_15_minutes(): void
    {
        // Use raw DB write so the timestamp bypasses
        // Eloquent's auto-touched updated_at. The
        // factory's auto-generated `updated_at` is
        // irrelevant -- only `created_at` drives the
        // edit-window check.
        $post = CommunityPost::factory()->create();
        \DB::table('community_posts')
            ->where('id', $post->id)
            ->update(['created_at' => now()->subMinutes(20)]);

        $this->assertFalse($post->fresh()->isEditableByAuthor());
    }

    public function test_is_editable_by_author_false_when_removed(): void
    {
        $post = CommunityPost::factory()->create([
            'created_at' => now()->subMinutes(5),
            'removed_at' => now(),
        ]);
        $this->assertFalse($post->fresh()->isEditableByAuthor());
    }
}
