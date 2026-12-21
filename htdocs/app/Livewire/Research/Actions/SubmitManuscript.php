<?php

declare(strict_types=1);

namespace App\Livewire\Research\Actions;

use App\Enums\Research\ManuscriptStatus;
use App\Jobs\Research\VerifyCitations;
use App\Models\ResearchManuscript;
use App\Models\ResearchVersion;
use App\Support\Research\ResearchDisclosures;
use App\Support\Research\ResearchReferences;
use App\Support\Research\ResearchRubrics;
use App\Support\Research\Scholarly\OrcidClient;
use App\Support\Throttle;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * SUBMIT a research manuscript.
 *
 * The action is the single mutation point of the submission: the
 * Livewire form calls it and the rules live here, so the form
 * and the action can never disagree about what is valid.
 *
 * What happens on submit:
 *
 *   1. The rules are checked (the title, the abstract, the body,
 *      the discipline, the keywords, the authors, the references
 *      and the disclosure).
 *   2. The authors are checked against ORCID -- an author may
 *      not claim somebody else's ORCID iD.
 *   3. The manuscript is written and its FIRST VERSION is
 *      written with it.
 *   4. The citation verification is queued. The peer review
 *      follows it IN THE QUEUE (see `VerifyCitations`), so the
 *      reviewers never read unverified citations.
 */
class SubmitManuscript
{
    public function __construct(
        private readonly OrcidClient $orcid,
        private readonly ResearchRubrics $rubrics,
    ) {}

    /**
     * The rules a submission has to satisfy.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxAuthors = (int) config('research.submission.max_authors', 20);
        $maxKeywords = (int) config('research.submission.max_keywords', 12);
        $maxReferences = (int) config('research.submission.max_references', 200);

        return [
            'title' => ['required', 'string', 'max:255'],
            'abstract' => ['required', 'string', 'max:'.(int) config('research.submission.max_abstract_length', 3000)],
            'bodyMarkdown' => ['required', 'string', 'max:'.(int) config('research.submission.max_body_length', 200000)],
            'discipline' => ['required', 'string', 'in:'.implode(',', array_keys($this->rubrics->disciplines()))],
            'keywords' => ['array', 'max:'.$maxKeywords],
            'keywords.*' => ['string', 'max:60'],
            'authors' => ['required', 'array', 'min:1', 'max:'.$maxAuthors],
            'authors.*.name' => ['required', 'string', 'max:255'],
            'authors.*.email' => ['nullable', 'email', 'max:255'],
            'authors.*.affiliation' => ['nullable', 'string', 'max:255'],
            'authors.*.orcid' => ['nullable', 'string', 'max:64'],
            'references' => ['array', 'max:'.$maxReferences],
            'references.*.raw' => ['nullable', 'string', 'max:1000'],
            'references.*.doi' => ['nullable', 'string', 'max:255'],
            'references.*.title' => ['nullable', 'string', 'max:500'],
            'references.*.authors' => ['array'],
            'references.*.authors.*' => ['string', 'max:255'],
            'references.*.year' => ['nullable', 'integer', 'min:1000', 'max:3000'],
            'disclosureUsed' => ['boolean'],
            'disclosureTools' => ['array'],
            'disclosureTools.*.name' => ['required', 'string', 'max:120'],
            'disclosureTools.*.version' => ['nullable', 'string', 'max:60'],
            'disclosureTools.*.purpose' => ['required', 'string', 'in:'.implode(',', ResearchDisclosures::purposes())],
            'disclosureStatement' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Submit a manuscript.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data): ResearchManuscript
    {
        $userId = Auth::id();

        if ($userId === null) {
            throw ValidationException::withMessages([
                'title' => [__('You must be signed in to submit a manuscript.')],
            ]);
        }

        $userId = (int) $userId;

        // The rate limit: five submissions a minute per account.
        Throttle::hit('research-submit:'.$userId, (int) config('research.submission.submit_rate_limit', 5), 60);

        $validator = Validator::make($data, $this->rules());

        $validator->validate();

        // The ORCID check: an author may not claim somebody
        // else's ORCID iD.
        $this->checkOrcids($validator->validated());

        $authors = ResearchReferences::normalizeAuthors($data['authors'] ?? []);

        // The corresponding author is always flagged: the first
        // one when the author did not say which it is.
        if ($authors !== [] && ! collect($authors)->contains(fn (array $author): bool => $author['corresponding'])) {
            $authors[0]['corresponding'] = true;
        }

        $manuscript = new ResearchManuscript([
            'user_id' => $userId,
            'title' => (string) $data['title'],
            'abstract' => (string) $data['abstract'],
            'body_markdown' => (string) $data['bodyMarkdown'],
            'discipline' => (string) $data['discipline'],
            'keywords' => $this->normalizeKeywords($data['keywords'] ?? []),
            'authors' => $authors,
            'references' => ResearchReferences::normalizeReferences($data['references'] ?? []),
            'ai_disclosure' => $this->normalizeDisclosure($data),
            'state' => ManuscriptStatus::Submitted,
            'submitted_at' => now(),
        ]);

        $manuscript->save();

        // The first version: the snapshot of what was submitted.
        $this->writeVersion($manuscript, $userId, null);

        // The citation verification goes into the queue. The
        // peer review follows it THERE (see `VerifyCitations`).
        VerifyCitations::dispatch($manuscript->id);

        return $manuscript;
    }

    /**
     * The keywords of a manuscript: trimmed, without the empties
     * and without the duplicates.
     *
     * @param  array<int, mixed>  $keywords
     * @return list<string>
     */
    private function normalizeKeywords(array $keywords): array
    {
        $seen = [];

        foreach ($keywords as $keyword) {
            if (! is_scalar($keyword)) {
                continue;
            }

            $keyword = trim((string) $keyword);

            if ($keyword === '') {
                continue;
            }

            $key = mb_strtolower($keyword);

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;

            $normalized[] = $keyword;
        }

        return $normalized ?? [];
    }

    /**
     * The AI-authorship disclosure of a submission.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeDisclosure(array $data): array
    {
        $tools = [];

        foreach (is_array($data['disclosureTools'] ?? null) ? $data['disclosureTools'] : [] as $tool) {
            if (! is_array($tool)) {
                continue;
            }

            $name = trim((string) ($tool['name'] ?? ''));

            if ($name === '') {
                continue;
            }

            $purpose = strtolower(trim((string) ($tool['purpose'] ?? 'other')));

            $tools[] = [
                'name' => $name,
                'version' => trim((string) ($tool['version'] ?? '')),
                'purpose' => in_array($purpose, ResearchDisclosures::purposes(), true) ? $purpose : 'other',
            ];
        }

        return [
            'used' => (bool) ($data['disclosureUsed'] ?? false) || $tools !== [],
            'tools' => $tools,
            'statement' => trim((string) ($data['disclosureStatement'] ?? '')),
        ];
    }

    /**
     * Check the ORCID iDs of the authors.
     *
     * @param  array<string, mixed>  $data
     */
    private function checkOrcids(array $data): void
    {
        $authors = ResearchReferences::normalizeAuthors($data['authors'] ?? []);

        foreach ($authors as $index => $author) {
            if ($author['orcid'] === '') {
                continue;
            }

            if ($this->orcid->matches($author['orcid'], $author['name'])) {
                continue;
            }

            throw ValidationException::withMessages([
                "authors.{$index}.orcid" => [__('This ORCID iD does not belong to :name.', ['name' => $author['name']])],
            ]);
        }
    }

    /**
     * Write the version of a manuscript.
     *
     * @param  int  $userId  The account that wrote it.
     * @param  string|null  $changeNote  What changed in it.
     */
    public function writeVersion(ResearchManuscript $manuscript, int $userId, ?string $changeNote): ResearchVersion
    {
        $next = ((int) $manuscript->versions()->max('version')) + 1;

        return ResearchVersion::create([
            'research_manuscript_id' => $manuscript->id,
            'version' => $next,
            'title' => $manuscript->title,
            'abstract' => $manuscript->abstract,
            'body_markdown' => $manuscript->body_markdown,
            'body_html' => $manuscript->body_html,
            'change_note' => $changeNote,
            'user_id' => $userId,
        ]);
    }
}
