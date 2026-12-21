<?php

declare(strict_types=1);

namespace App\Livewire\Research;

use App\Enums\Research\ReviewerPersona;
use App\Models\ResearchManuscript;
use App\Models\ResearchReview;
use App\Support\Seo;
use App\Support\SeoContext;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The published ARTICLE at `/research/articles/{slug}`.
 *
 * The page is the promise of the engine made visible. Beneath
 * the article itself it shows:
 *
 *   - the CITATIONS with their verification state (which of them
 *     resolve, and which of them do not);
 *   - the AI PEER REVIEW REPORTS -- every persona's report, the
 *     model that wrote it, the rubric it was scored against, the
 *     scores and the actionable feedback;
 *   - the REVISION HISTORY (v1, v2, v3, ...) with the author's
 *     own notes about what changed;
 *   - the AI-AUTHORSHIP DISCLOSURE;
 *   - the license (CC-BY 4.0 by default) and the DOI.
 *
 * Nothing of this is hidden behind a login: an accepted article
 * is free for the world to read, and so is the record of how it
 * got there.
 *
 * @property-read ResearchManuscript $manuscript
 * @property-read list<array<string, mixed>> $citations
 * @property-read list<array<string, mixed>> $problemCitations
 * @property-read array{used: bool, tools: list<array{name: string, version: string, purpose: string}>, statement: string} $disclosure
 * @property-read Collection<int, ResearchReview> $publishedReviews
 */
#[Layout('layouts.landing')]
#[Title('Article')]
class Show extends Component
{
    /**
     * The manuscript the page shows.
     *
     * It is LOCKED: the browser may not hand a different
     * manuscript to the component.
     */
    #[Locked]
    public ResearchManuscript $manuscript;

    /**
     * The article.
     *
     * A published article is public. An unpublished one is
     * visible to its author and to the editors -- and to nobody
     * else, so it is a 404 rather than a 403 (the existence of
     * the manuscript must not leak).
     */
    public function mount(ResearchManuscript $manuscript): void
    {
        if (! Gate::forUser(auth()->user())->allows('view', $manuscript)) {
            abort(404);
        }

        $this->manuscript = $manuscript->load(['versions', 'reviews', 'user']);
    }

    /**
     * The citations of the article.
     *
     * @return list<array<string, mixed>>
     */
    #[Computed]
    public function citations(): array
    {
        return $this->manuscript->citationRows();
    }

    /**
     * The citations that need the author's attention.
     *
     * @return list<array<string, mixed>>
     */
    #[Computed]
    public function problemCitations(): array
    {
        return $this->manuscript->problemCitations();
    }

    /**
     * The AI-authorship disclosure of the article.
     *
     * @return array{used: bool, tools: list<array{name: string, version: string, purpose: string}>, statement: string}
     */
    #[Computed]
    public function disclosure(): array
    {
        return $this->manuscript->disclosure();
    }

    /**
     * The reviews that are PUBLISHED with the article.
     *
     * A review scores a VERSION, not a manuscript -- so the
     * published reports are the ones of the LATEST VERSION THAT
     * HAS BEEN REVIEWED. That matters when a revision was filed
     * but has not been reviewed yet: the article still publishes
     * the reviews it actually has, instead of publishing none.
     *
     * @return Collection<int, ResearchReview>
     */
    #[Computed]
    public function publishedReviews(): Collection
    {
        $personaOrder = array_flip(array_map(
            fn (ReviewerPersona $persona): string => $persona->value,
            ReviewerPersona::cases(),
        ));

        $versionIds = $this->manuscript->versions->pluck('id')->reverse();

        foreach ($versionIds as $versionId) {
            $reviews = $this->manuscript->reviews
                ->where('research_version_id', $versionId)
                ->sortBy(fn (ResearchReview $review): int => $personaOrder[$review->persona->value])
                ->values();

            if ($reviews->isNotEmpty()) {
                return $reviews;
            }
        }

        return collect();
    }

    /**
     * Render the page.
     */
    public function render(): View
    {
        app(SeoContext::class)->set(Seo::forResearchArticle($this->manuscript));

        return view('livewire.research.show', [
            'manuscript' => $this->manuscript,
            'citations' => $this->citations,
            'problemCitations' => $this->problemCitations,
            'disclosure' => $this->disclosure,
            'publishedReviews' => $this->publishedReviews,
        ]);
    }
}
