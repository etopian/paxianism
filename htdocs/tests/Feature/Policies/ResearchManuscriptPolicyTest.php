<?php

declare(strict_types=1);

namespace Tests\Feature\Policies;

use App\Enums\Research\ManuscriptStatus;
use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Models\ResearchManuscript;
use App\Models\Role;
use App\Models\User;
use App\Policies\ResearchManuscriptPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The authorization of the research manuscripts.
 *
 * A manuscript is USER-scoped: the corresponding author is an
 * account, and the co-authors are named in the manuscript's own
 * author list (they do not have to have accounts at all).
 *
 * There are three kinds of viewer: the AUTHOR, the EDITORS (the
 * accounts that hold the `review-research` permission) and
 * EVERYBODY ELSE -- who sees the published articles and nothing
 * else.
 */
class ResearchManuscriptPolicyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The policy under test.
     */
    private function policy(): ResearchManuscriptPolicy
    {
        return new ResearchManuscriptPolicy;
    }

    /**
     * An account that holds the editorial permission.
     */
    private function editor(): User
    {
        $user = User::factory()->create();

        $user->roles()->attach(
            Role::query()->where('name', 'admin')->firstOrFail()->id
        );

        return $user->refresh();
    }

    public function test_a_published_article_is_visible_to_everybody(): void
    {
        $manuscript = ResearchManuscript::factory()->published()->create();

        $this->assertTrue($this->policy()->view(null, $manuscript));
        $this->assertTrue($this->policy()->view(User::factory()->create(), $manuscript));
    }

    public function test_an_unpublished_manuscript_is_not_visible_to_a_stranger(): void
    {
        $manuscript = ResearchManuscript::factory()->underReview()->create();

        $this->assertFalse($this->policy()->view(null, $manuscript));
        $this->assertFalse($this->policy()->view(User::factory()->create(), $manuscript));
    }

    public function test_an_unpublished_manuscript_is_visible_to_its_author(): void
    {
        $author = User::factory()->create();

        $manuscript = ResearchManuscript::factory()->underReview()->create([
            'user_id' => $author->id,
        ]);

        $this->assertTrue($this->policy()->view($author, $manuscript));
    }

    public function test_an_unpublished_manuscript_is_visible_to_an_editor(): void
    {
        $manuscript = ResearchManuscript::factory()->underReview()->create();

        $this->assertTrue($this->policy()->view($this->editor(), $manuscript));
    }

    public function test_only_the_author_may_edit_a_manuscript(): void
    {
        $author = User::factory()->create();
        $stranger = User::factory()->create();

        $manuscript = ResearchManuscript::factory()->create([
            'user_id' => $author->id,
            'state' => ManuscriptStatus::Draft->value,
        ]);

        $this->assertTrue($this->policy()->update($author, $manuscript));
        $this->assertFalse($this->policy()->update($stranger, $manuscript));
    }

    public function test_a_manuscript_under_review_may_not_be_edited(): void
    {
        $author = User::factory()->create();

        $manuscript = ResearchManuscript::factory()->create([
            'user_id' => $author->id,
            'state' => ManuscriptStatus::UnderReview->value,
        ]);

        // The text is frozen while it is under review: the
        // reviewers score what was submitted.
        $this->assertFalse($this->policy()->update($author, $manuscript));
    }

    public function test_a_manuscript_the_editors_sent_back_may_be_edited(): void
    {
        $author = User::factory()->create();

        $manuscript = ResearchManuscript::factory()->create([
            'user_id' => $author->id,
            'state' => ManuscriptStatus::RevisionRequested->value,
        ]);

        $this->assertTrue($this->policy()->update($author, $manuscript));
    }

    public function test_only_the_editors_may_decide(): void
    {
        $manuscript = ResearchManuscript::factory()->underReview()->create();

        $this->assertTrue($this->policy()->decide($this->editor(), $manuscript));
        $this->assertFalse($this->policy()->decide(User::factory()->create(), $manuscript));
    }

    public function test_only_the_editors_may_publish(): void
    {
        $manuscript = ResearchManuscript::factory()->accepted()->create();

        $this->assertTrue($this->policy()->publish($this->editor(), $manuscript));
        $this->assertFalse($this->policy()->publish(User::factory()->create(), $manuscript));
    }

    public function test_the_reports_of_an_unpublished_manuscript_are_private(): void
    {
        $author = User::factory()->create();
        $stranger = User::factory()->create();

        $manuscript = ResearchManuscript::factory()->underReview()->create([
            'user_id' => $author->id,
        ]);

        $this->assertTrue($this->policy()->viewReviews($author, $manuscript));
        $this->assertTrue($this->policy()->viewReviews($this->editor(), $manuscript));
        $this->assertFalse($this->policy()->viewReviews($stranger, $manuscript));
        $this->assertFalse($this->policy()->viewReviews(null, $manuscript));
    }

    public function test_the_reports_of_a_published_article_are_public(): void
    {
        $manuscript = ResearchManuscript::factory()->published()->create();

        $this->assertTrue($this->policy()->viewReviews(null, $manuscript));
    }

    public function test_a_published_article_may_not_be_withdrawn(): void
    {
        $author = User::factory()->create();

        $manuscript = ResearchManuscript::factory()->published()->create([
            'user_id' => $author->id,
        ]);

        // A published article is a fact by now.
        $this->assertFalse($this->policy()->withdraw($author, $manuscript));
    }

    public function test_the_editorial_queue_is_for_the_editors(): void
    {
        $this->assertTrue($this->policy()->viewQueue($this->editor()));
        $this->assertFalse($this->policy()->viewQueue(User::factory()->create()));
        $this->assertFalse($this->policy()->viewQueue(null));
    }

    public function test_the_editorial_permission_is_held_by_the_admin_role(): void
    {
        // The permission is granted by the ROLE, and the seeder
        // links the two -- so the database and the code can
        // never drift apart.
        $this->assertTrue(UserRole::Admin->hasPermission(UserPermission::ReviewResearch));

        // And the permission row exists in a migrated database.
        $this->assertDatabaseHas('permissions', ['name' => UserPermission::ReviewResearch->value]);
    }
}
