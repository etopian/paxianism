<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\GeneratesUniqueResearchSlugs;
use App\Enums\Research\CitationStatus;
use App\Enums\Research\EditorialDecision;
use App\Enums\Research\ManuscriptStatus;
use App\Support\MarkdownRenderer;
use App\Support\Research\ResearchDisclosures;
use App\Support\Research\ResearchReferences;
use App\Support\Research\ResearchRubrics;
use Database\Factories\ResearchManuscriptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Laravel\Scout\Searchable;

/**
 * A research manuscript -- an article of the journal.
 *
 * A manuscript is USER-scoped: the corresponding author is an
 * account, and the co-authors are named in the `authors` JSON
 * column (they do not have to have accounts at all -- a group of
 * researchers outside the platform can submit together).
 *
 * The body is markdown; the HTML is the RENDERED body, cached on
 * save through `App\Support\MarkdownRenderer` -- the ONLY
 * sanctioned way to turn user markdown into HTML in this app.
 *
 * The three JSON columns hold the parts of a manuscript that are
 * structured rather than prose:
 *
 *   keywords       -- the keywords (an array of strings).
 *   authors        -- the author list (an array of objects).
 *   references     -- the citation list (an array of objects).
 *   ai_disclosure  -- the AI-authorship disclosure (an object).
 *
 * They are read through the small helpers on `App\Support\
 * Research\ResearchReferences` and `App\Support\Research\
 * ResearchDisclosures`, so the views never have to remember the
 * shape of the arrays.
 *
 * @property int $id
 * @property int $user_id
 * @property string $slug
 * @property string $title
 * @property string $abstract
 * @property string $body_markdown
 * @property string $body_html
 * @property string $discipline
 * @property array<int, string>|null $keywords
 * @property array<int, array<string, mixed>>|null $authors
 * @property array<int, array<string, mixed>>|null $references
 * @property array<string, mixed>|null $ai_disclosure
 * @property ManuscriptStatus $state
 * @property string|null $doi
 * @property Carbon|null $published_at
 * @property Carbon|null $submitted_at
 * @property Carbon|null $citations_verified_at
 * @property Carbon|null $reviews_completed_at
 * @property EditorialDecision|null $decision
 * @property string|null $decision_note
 * @property Carbon|null $decided_at
 * @property int|null $decided_by
 * @property float|null $similarity_score
 * @property int|null $similar_to
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 * @property-read Collection<int, ResearchVersion> $versions
 * @property-read Collection<int, ResearchReview> $reviews
 */
#[Fillable([
    'user_id',
    'slug',
    'title',
    'abstract',
    'body_markdown',
    'body_html',
    'discipline',
    'keywords',
    'authors',
    'references',
    'ai_disclosure',
    'state',
    'doi',
    'published_at',
    'submitted_at',
    'citations_verified_at',
    'reviews_completed_at',
    'decision',
    'decision_note',
    'decided_at',
    'decided_by',
    'similarity_score',
    'similar_to',
])]
class ResearchManuscript extends Model
{
    /** @use HasFactory<ResearchManuscriptFactory> */
    use GeneratesUniqueResearchSlugs, HasFactory, Searchable;

    /**
     * Bootstrap the model.
     *
     * Three concerns live in the `saving` hook (so they run on
     * UPDATE as well as on CREATE):
     *
     *  1. Slug auto-generation from the title when the slug is
     *     empty.
     *  2. The rendered body: the HTML is (re)built from the
     *     markdown on every save, so it can never drift away
     *     from the source.
     *  3. The trimming of the free text -- a trailing space is
     *     invisible in the form but visible in the page title.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::saving(function (self $manuscript): void {
            if (empty($manuscript->slug)) {
                $manuscript->slug = static::generateUniqueResearchSlug(
                    $manuscript->title ?? '',
                );
            }

            $manuscript->title = trim((string) $manuscript->title);
            $manuscript->abstract = trim((string) $manuscript->abstract);
            $manuscript->body_markdown = trim((string) $manuscript->body_markdown);

            $manuscript->body_html = app(MarkdownRenderer::class)->render(
                $manuscript->body_markdown,
            );
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'keywords' => 'array',
            'authors' => 'array',
            'references' => 'array',
            'ai_disclosure' => 'array',
            'state' => ManuscriptStatus::class,
            'decision' => EditorialDecision::class,
            'published_at' => 'datetime',
            'submitted_at' => 'datetime',
            'citations_verified_at' => 'datetime',
            'reviews_completed_at' => 'datetime',
            'decided_at' => 'datetime',
            'similarity_score' => 'float',
        ];
    }

    /**
     * The corresponding author -- the account that owns the
     * submission.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The revision history.
     *
     * @return HasMany<ResearchVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(ResearchVersion::class)->orderBy('version');
    }

    /**
     * The peer review reports.
     *
     * @return HasMany<ResearchReview, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(ResearchReview::class);
    }

    /**
     * Use the slug as the route key.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * The scope of the PUBLISHED articles.
     *
     * @param  Builder<$this>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('state', ManuscriptStatus::Published->value);
    }

    /**
     * The scope of the articles that are not published yet --
     * the ones only their author and the editors may see.
     *
     * @param  Builder<$this>  $query
     */
    public function scopeUnpublished(Builder $query): void
    {
        $query->where('state', '!=', ManuscriptStatus::Published->value);
    }

    /**
     * Whether the manuscript is published.
     */
    public function isPublished(): bool
    {
        return $this->state === ManuscriptStatus::Published;
    }

    /**
     * The names of the authors, in order.
     *
     * @return list<string>
     */
    public function authorNames(): array
    {
        return ResearchReferences::authorNames($this->authors);
    }

    /**
     * The name of the corresponding author.
     */
    public function correspondingAuthor(): ?string
    {
        return ResearchReferences::correspondingAuthor($this->authors);
    }

    /**
     * The citations of the manuscript, with their verification
     * state.
     *
     * @return list<array<string, mixed>>
     */
    public function citationRows(): array
    {
        return ResearchReferences::rows($this->references);
    }

    /**
     * The citations that need the author's attention -- the ones
     * that did not resolve, or resolved to a different work.
     *
     * @return list<array<string, mixed>>
     */
    public function problemCitations(): array
    {
        return array_values(array_filter(
            $this->citationRows(),
            static fn (array $row): bool => ($row['status'] ?? null) instanceof CitationStatus
                && $row['status']->isProblem(),
        ));
    }

    /**
     * The AI-authorship disclosure of the manuscript.
     *
     * @return array{used: bool, tools: list<array{name: string, version: string, purpose: string}>, statement: string}
     */
    public function disclosure(): array
    {
        return ResearchDisclosures::normalize($this->ai_disclosure);
    }

    /**
     * The discipline's rubric -- the criteria the reviewers
     * scored the article against.
     *
     * @return array<string, mixed>
     */
    public function rubric(): array
    {
        return app(ResearchRubrics::class)->rubric($this->discipline);
    }

    /**
     * The average of the reviewers' overall scores.
     */
    public function averageScore(): ?float
    {
        $scores = $this->reviews->map(fn (ResearchReview $review): float => $review->overall_score);

        if ($scores->isEmpty()) {
            return null;
        }

        return round((float) $scores->avg(), 2);
    }

    /**
     * The reviews of the CURRENT version -- the ones that count.
     *
     * @return Collection<int, ResearchReview>
     */
    public function currentVersionReviews(): Collection
    {
        $versionId = $this->currentVersion()?->id;

        if ($versionId === null) {
            return $this->reviews;
        }

        return $this->reviews->where('research_version_id', $versionId)->values();
    }

    /**
     * The newest version of the manuscript.
     */
    public function currentVersion(): ?ResearchVersion
    {
        return $this->versions->last();
    }

    /**
     * Whether the signed-in account may see the manuscript.
     *
     * The rule itself lives in the policy
     * (`ResearchManuscriptPolicy::view`); this is the cheap
     * check the views use.
     */
    public function isVisibleTo(?User $viewer): bool
    {
        return Gate::forUser($viewer)->allows('view', $this);
    }

    /**
     * Whether the signed-in account owns the manuscript.
     */
    public function isOwnedBy(?User $viewer): bool
    {
        return $viewer !== null && $viewer->id === $this->user_id;
    }

    /**
     * Whether the manuscript may be edited by its author right
     * now.
     */
    public function isEditableByAuthor(): bool
    {
        return $this->state->isEditable();
    }

    /**
     * The search index payload.
     *
     * Only the PUBLIC articles are indexed: an unpublished
     * manuscript is not for the search engines.
     *
     * @return array<string, mixed>
     */
    public function toSearchableArray(): array
    {
        return [
            'id' => (string) $this->id,
            'title' => $this->title,
            'abstract' => $this->abstract,
            'body_text' => strip_tags($this->body_html ?? ''),
            'authors' => $this->authorNames(),
            'keywords' => $this->keywords ?? [],
            'discipline' => $this->discipline,
            'published_at' => $this->published_at?->timestamp,
        ];
    }

    /**
     * Whether the manuscript belongs in the search index.
     */
    public function shouldBeSearchable(): bool
    {
        return $this->isPublished();
    }

    /**
     * The label the card and the page show.
     */
    public function excerpt(int $limit = 220): string
    {
        $text = trim(strip_tags($this->body_html ?? ''));

        if ($text === '') {
            $text = trim($this->abstract);
        }

        if (mb_strlen($text) <= $limit) {
            return $text;
        }

        return rtrim(mb_substr($text, 0, $limit)).'…';
    }
}
