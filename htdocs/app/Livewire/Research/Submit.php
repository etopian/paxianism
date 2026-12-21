<?php

declare(strict_types=1);

namespace App\Livewire\Research;

use App\Livewire\Research\Actions\SubmitManuscript;
use App\Support\Research\ResearchDisclosures;
use App\Support\Research\ResearchRubrics;
use App\Support\Research\Scholarly\OrcidClient;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The SUBMISSION FORM at `/research/submit`.
 *
 * A manuscript is submitted by an ACCOUNT (the corresponding
 * author). The co-authors are named in the form -- they do not
 * have to have accounts on the platform, which is what lets a
 * group of researchers outside the platform publish together.
 *
 * The form is the only place the submission rules live for the
 * BROWSER: the action behind it (`SubmitManuscript`) holds the
 * same rules, so the two can never disagree.
 *
 * The disclosure fields are part of the form: which AI tools took
 * part in the writing, what they did, and who is accountable for
 * the result.
 *
 * @property-read array<string, array{name: string, description: string}> $disciplines
 * @property-read list<string> $purposes
 */
#[Layout('layouts.landing')]
#[Title('Submit a manuscript')]
class Submit extends Component
{
    /**
     * The title of the manuscript.
     */
    public string $title = '';

    /**
     * The abstract of the manuscript.
     */
    public string $abstract = '';

    /**
     * The body of the manuscript (markdown).
     */
    public string $bodyMarkdown = '';

    /**
     * The track the manuscript is filed under.
     */
    public string $discipline = '';

    /**
     * The keywords.
     *
     * @var list<string>
     */
    public array $keywords = [];

    /**
     * The keyword the author is typing.
     *
     * It is kept apart from the list so the field stays empty
     * after a keyword is added.
     */
    public string $keyword = '';

    /**
     * The authors.
     *
     * @var list<array{name: string, email: string, affiliation: string, orcid: string, corresponding: bool}>
     */
    public array $authors = [];

    /**
     * The references.
     *
     * @var list<array{raw: string, doi: string, title: string, authors: list<string>, year: string}>
     */
    public array $references = [];

    /**
     * Whether an AI tool took part in the writing.
     */
    public bool $disclosureUsed = false;

    /**
     * The AI tools that took part.
     *
     * @var list<array{name: string, version: string, purpose: string}>
     */
    public array $disclosureTools = [];

    /**
     * The author's accountability statement.
     */
    public string $disclosureStatement = '';

    /**
     * Mount the form: the author list starts with the signed-in
     * account's own name.
     */
    public function mount(): void
    {
        $user = Auth::user();

        if ($user === null) {
            abort(403);
        }

        $disciplines = array_keys($this->disciplines());
        $this->discipline = $disciplines[0] ?? '';

        $this->authors = [[
            'name' => $user->name,
            'email' => $user->email,
            'affiliation' => '',
            'orcid' => '',
            'corresponding' => true,
        ]];
    }

    /**
     * The tracks the journal runs.
     *
     * @return array<string, array{name: string, description: string}>
     */
    #[Computed]
    public function disciplines(): array
    {
        return app(ResearchRubrics::class)->disciplines();
    }

    /**
     * The purposes an AI tool may have taken part in.
     *
     * @return list<string>
     */
    #[Computed]
    public function purposes(): array
    {
        return ResearchDisclosures::purposes();
    }

    /**
     * Add a keyword to the list.
     */
    public function addKeyword(): void
    {
        $keyword = trim($this->keyword);

        if ($keyword === '') {
            return;
        }

        $max = (int) config('research.submission.max_keywords', 12);

        if (count($this->keywords) >= $max) {
            return;
        }

        $this->keywords = [...$this->keywords, $keyword];
        $this->keyword = '';
    }

    /**
     * Remove a keyword from the list.
     */
    public function removeKeyword(int $index): void
    {
        if (! array_key_exists($index, $this->keywords)) {
            return;
        }

        // The entry is removed from a COPY of the list: the
        // property keeps its list shape.
        $keywords = $this->keywords;

        unset($keywords[$index]);

        $this->keywords = array_values($keywords);
    }

    /**
     * Add an author to the list.
     */
    public function addAuthor(): void
    {
        $max = (int) config('research.submission.max_authors', 20);

        if (count($this->authors) >= $max) {
            return;
        }

        $this->authors = [...$this->authors, [
            'name' => '',
            'email' => '',
            'affiliation' => '',
            'orcid' => '',
            'corresponding' => false,
        ]];
    }

    /**
     * Remove an author from the list.
     */
    public function removeAuthor(int $index): void
    {
        // The corresponding author may not be removed -- a
        // manuscript always has one.
        if (! array_key_exists($index, $this->authors)) {
            return;
        }

        if ($this->authors[$index]['corresponding']) {
            return;
        }

        $authors = $this->authors;

        unset($authors[$index]);

        $this->authors = array_values($authors);
    }

    /**
     * Make one author the corresponding one.
     */
    public function setCorresponding(int $index): void
    {
        if (! array_key_exists($index, $this->authors)) {
            return;
        }

        foreach ($this->authors as $key => $author) {
            $this->authors[$key]['corresponding'] = $key === $index;
        }
    }

    /**
     * Add a reference to the list.
     */
    public function addReference(): void
    {
        $max = (int) config('research.submission.max_references', 200);

        if (count($this->references) >= $max) {
            return;
        }

        $this->references = [...$this->references, [
            'raw' => '',
            'doi' => '',
            'title' => '',
            'authors' => [],
            'year' => '',
        ]];
    }

    /**
     * Remove a reference from the list.
     */
    public function removeReference(int $index): void
    {
        if (! array_key_exists($index, $this->references)) {
            return;
        }

        $references = $this->references;

        unset($references[$index]);

        $this->references = array_values($references);
    }

    /**
     * Add an AI tool to the disclosure.
     */
    public function addDisclosureTool(): void
    {
        $this->disclosureTools = [...$this->disclosureTools, [
            'name' => '',
            'version' => '',
            'purpose' => 'drafting',
        ]];
    }

    /**
     * Remove an AI tool from the disclosure.
     */
    public function removeDisclosureTool(int $index): void
    {
        if (! array_key_exists($index, $this->disclosureTools)) {
            return;
        }

        $tools = $this->disclosureTools;

        unset($tools[$index]);

        $this->disclosureTools = array_values($tools);
    }

    /**
     * Submit the manuscript.
     */
    public function submit(): void
    {
        $action = new SubmitManuscript(
            app(OrcidClient::class),
            app(ResearchRubrics::class),
        );

        try {
            $manuscript = $action->execute([
                'title' => $this->title,
                'abstract' => $this->abstract,
                'bodyMarkdown' => $this->bodyMarkdown,
                'discipline' => $this->discipline,
                'keywords' => $this->keywords,
                'authors' => $this->authors,
                'references' => $this->references,
                'disclosureUsed' => $this->disclosureUsed,
                'disclosureTools' => $this->disclosureTools,
                'disclosureStatement' => $this->disclosureStatement,
            ]);
        } catch (ValidationException $exception) {
            // The errors are shown by the form; nothing to do
            // here.
            throw $exception;
        }

        $this->reset([
            'title',
            'abstract',
            'bodyMarkdown',
            'keywords',
            'keyword',
            'references',
            'disclosureUsed',
            'disclosureTools',
            'disclosureStatement',
        ]);

        $this->dispatch('research-submitted', manuscriptId: $manuscript->id);

        $this->redirectRoute('research.submissions', navigate: true);
    }

    /**
     * Render the page.
     */
    public function render(): View
    {
        return view('livewire.research.submit', [
            'disciplines' => $this->disciplines,
            'purposes' => $this->purposes,
        ]);
    }
}
