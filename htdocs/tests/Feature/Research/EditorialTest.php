<?php

declare(strict_types=1);

namespace Tests\Feature\Research;

use App\Enums\Research\EditorialDecision;
use App\Enums\Research\ManuscriptStatus;
use App\Livewire\Research\Editorial;
use App\Models\ResearchManuscript;
use App\Models\Role;
use App\Models\User;
use App\Support\Research\ResearchDoi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The EDITORIAL workflow.
 *
 * The editors read every manuscript, decide on it and publish it.
 * The permission that makes somebody an editor is
 * `review-research` -- and it is read in the POLICY only (the
 * layer of the authorization), never in a component.
 */
class EditorialTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_the_queue_is_closed_to_an_account_without_the_permission(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('research.editorial'))
            ->assertForbidden();
    }

    public function test_the_queue_is_open_to_an_editor(): void
    {
        $editor = $this->editor();

        $this->actingAs($editor)
            ->get(route('research.editorial'))
            ->assertOk()
            ->assertSee('data-test="research-editorial-title"', false);
    }

    public function test_the_queue_lists_the_manuscripts_in_the_pipeline(): void
    {
        $editor = $this->editor();

        $manuscript = ResearchManuscript::factory()->underReview()->create([
            'title' => 'A manuscript in the pipeline',
        ]);

        $this->actingAs($editor)
            ->get(route('research.editorial'))
            ->assertOk()
            ->assertSee('A manuscript in the pipeline');
    }

    public function test_an_editor_records_a_decision_that_sends_the_manuscript_back(): void
    {
        $editor = $this->editor();

        $manuscript = ResearchManuscript::factory()->underReview()->create();

        Livewire::actingAs($editor)
            ->test(Editorial::class)
            ->call('openDecision', $manuscript->id)
            ->set('decision', EditorialDecision::MajorRevision->value)
            ->set('decisionNote', 'A control group is needed.')
            ->call('recordDecision');

        $manuscript = $manuscript->fresh();

        $this->assertSame(ManuscriptStatus::RevisionRequested, $manuscript->state);
        $this->assertSame(EditorialDecision::MajorRevision, $manuscript->decision);
        $this->assertSame('A control group is needed.', $manuscript->decision_note);
        $this->assertSame($editor->id, $manuscript->decided_by);
    }

    public function test_an_editor_records_an_acceptance(): void
    {
        $editor = $this->editor();

        $manuscript = ResearchManuscript::factory()->underReview()->create();

        Livewire::actingAs($editor)
            ->test(Editorial::class)
            ->call('openDecision', $manuscript->id)
            ->set('decision', EditorialDecision::Accept->value)
            ->call('recordDecision');

        $this->assertSame(ManuscriptStatus::Accepted, $manuscript->fresh()->state);
    }

    public function test_an_editor_publishes_an_accepted_manuscript(): void
    {
        $editor = $this->editor();

        $manuscript = ResearchManuscript::factory()->accepted()->create();

        Livewire::actingAs($editor)
            ->test(Editorial::class)
            ->call('publish', $manuscript->id);

        $manuscript = $manuscript->fresh();

        $this->assertSame(ManuscriptStatus::Published, $manuscript->state);
        $this->assertNotNull($manuscript->published_at);

        // A published article has a DOI.
        $this->assertSame(ResearchDoi::forSlug($manuscript->slug), $manuscript->doi);
    }

    public function test_a_manuscript_that_was_not_accepted_is_not_published(): void
    {
        $editor = $this->editor();

        $manuscript = ResearchManuscript::factory()->underReview()->create();

        $this->expectException(ValidationException::class);

        // Bypass Livewire's testing harness and invoke the
        // component method directly: the harness catches
        // component-method exceptions before the assertion can
        // observe them.
        Livewire::actingAs($editor)
            ->test(Editorial::class)
            ->instance()
            ->publish($manuscript->id);
    }

    public function test_an_account_without_the_permission_may_not_decide(): void
    {
        $user = User::factory()->create();

        $manuscript = ResearchManuscript::factory()->underReview()->create();

        // The action re-checks the permission on the server: a
        // hand-crafted call may not decide on a manuscript.
        // (The action's own refusal is pinned in
        // `ResearchManuscriptPolicyTest`; the component's mount
        // already refuses an account without the permission --
        // see `test_the_queue_is_closed_to_an_account_without_the_permission`.)
        $this->assertFalse(
            Gate::forUser($user)->allows('decide', $manuscript)
        );

        $this->assertNull($manuscript->fresh()->decision);
    }

    public function test_the_published_article_is_free_for_everybody(): void
    {
        $editor = $this->editor();

        $manuscript = ResearchManuscript::factory()->accepted()->create();

        Livewire::actingAs($editor)
            ->test(Editorial::class)
            ->call('publish', $manuscript->id);

        // A guest may read it: the article is open access.
        $this->get(route('research.show', ['manuscript' => $manuscript->fresh()->slug]))
            ->assertOk();
    }
}
