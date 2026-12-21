# Iqra Open Research (اقرأ للأبحاث المفتوحة)

The scholarly publishing engine that ships with the application.

An **open-access, AI-reviewed journal** that anybody may launch
and run: clone the repo, point the `.env` at a journal name and
an LLM provider, and the whole workflow -- from the manuscript
submission to the verified CC-BY 4.0 publication -- is there.

The name comes from the foundational call to read, seek and
verify knowledge. The engine removes the financial and technical
barriers of traditional academic publishing without giving up the
parts that matter: every citation is checked, every article is
reviewed by three independent reviewers, and the whole record of
how an article got published is published beneath it.

---

## 1. What it does

| Capability | Where |
| --- | --- |
| A configurable journal (name, masthead, ISSN, tracks) | `config/research.php` |
| Manuscript submission by an account, co-authors named in the form | `App\Livewire\Research\Submit` |
| Automated citation verification (OpenAlex + Crossref) | `App\Jobs\Research\VerifyCitations` |
| Multi-agent AI peer review (three reviewer personas) | `App\Jobs\Research\RunPeerReview` |
| The editors' desk (decide, publish) | `App\Livewire\Research\Editorial` |
| Radical review transparency (the published record) | `App\Livewire\Research\Show` |
| AI-authorship disclosure | `App\Support\Research\ResearchDisclosures` |
| Google Scholar / Highwire Press indexing tags | `App\Support\Seo::forResearchArticle()` |
| OAI-PMH harvesting (OpenAIRE, CORE, DOAJ) | `GET /research/oai` |
| Open-access publication under CC-BY 4.0 | `config/research.php` (`journal.license`) |

---

## 2. The domain model

Four tables, all prefixed `research_`:

### `research_manuscripts`

The article. It is **USER-scoped**, not persona-scoped: a
scholarly article is the work of an ACCOUNT (the corresponding
author), and the co-authors are named in the `authors` JSON
column -- they do not have to have accounts on the platform at
all. That is what lets a group of researchers outside the
platform publish together.

| Column | What it holds |
| --- | --- |
| `user_id` | The corresponding author (the account that owns it) |
| `slug` | The permanent URL component; the DOI is minted from it |
| `title`, `abstract`, `body_markdown`, `body_html` | The article. The HTML is the RENDERED body, cached on save through `App\Support\MarkdownRenderer` (the only sanctioned way to turn user markdown into HTML in this app) |
| `discipline` | The track the article is filed under (a key of `research.disciplines`) |
| `keywords`, `authors`, `references`, `ai_disclosure` | The JSON columns (read through `App\Support\Research\ResearchReferences` and `App\Support\Research\ResearchDisclosures`) |
| `state` | The `ManuscriptStatus` enum's value |
| `doi`, `published_at`, `submitted_at` | The publication facts |
| `citations_verified_at`, `reviews_completed_at` | How far the pipeline has come |
| `decision`, `decision_note`, `decided_at`, `decided_by` | The editors' decision (published with the article) |
| `similarity_score`, `similar_to` | The similarity check against the published articles |

### `research_versions`

The **revision history**: one row per submission and per revision,
holding the title, the abstract and the body as they were at that
moment plus the author's own note about what changed.

A revision is a NEW VERSION, never an edit in place: the text is
frozen while a manuscript is under review, so the reviewers score
what was submitted. The trail is published with the accepted
article.

### `research_reviews`

One AI peer review report: the reviewer persona, the **model**
that wrote it, the **rubric** it was scored against, the scores
(one per criterion), the weighted total, the recommendation, and
the actionable feedback (the summary, the strengths, the
weaknesses and the questions).

The model and the rubric travel with the report on purpose: a
score without the criteria it was measured against means nothing,
and the whole promise of the engine is that a reader can see how
the numbers were produced.

### The enums

| Enum | The cases |
| --- | --- |
| `App\Enums\Research\ManuscriptStatus` | `draft`, `submitted`, `under_review`, `revision_requested`, `accepted`, `published`, `rejected` |
| `App\Enums\Research\CitationStatus` | `pending`, `verified`, `mismatch`, `not_found` |
| `App\Enums\Research\ReviewerPersona` | `methodology`, `literature`, `clarity` |
| `App\Enums\Research\EditorialDecision` | `accept`, `minor_revision`, `major_revision`, `reject` |

---

## 3. The pipeline

```
submit ──▶ VerifyCitations ──▶ RunPeerReview ──▶ decision ──▶ publish
             (queue)              (queue)          (editor)     (editor)
```

**The order lives in the JOBS, not in the states.** The citation
verification job finishes and *then* dispatches the peer review,
so the queue itself guarantees that the reviewers never read
unverified citations. The states only say where a manuscript
stands.

### The citation verification

`App\Support\Research\CitationVerifier` answers one question
about one reference: does it point at a real work -- and at the
work the author meant?

1. Does the reference carry a DOI? Then ask **Crossref** (the
   DOI registry -- the authority) and **OpenAlex** (the work
   graph) about it.
2. Does it carry a title? Then ask both for the works whose
   title matches.
3. Did anything come back? Then compare it with the reference:
   the title decides, the authors break the tie
   (`App\Support\Research\Similarity`).

The outcome is one of the `CitationStatus` cases:

| Status | What it means |
| --- | --- |
| `verified` | The record was found and it MATCHES. |
| `mismatch` | The record was found and it is a **DIFFERENT** work -- the hallucinated citation. It resolves, it just is not what the author meant. |
| `not_found` | Nothing was found for the DOI or the title. |
| `pending` | The verification has not run yet. |

The distinction between `mismatch` and `not_found` is the point
of the whole exercise: a broken DOI is a typo, a mismatch is a
citation to the wrong work.

An unreachable API is **not** an error: the reference is reported
as `not_found` and the pipeline moves on. A scholarly API being
down must never stop a manuscript -- it must only make the
verification thinner, and the thinning is visible in the report.

### The multi-agent peer review

A manuscript is judged by **three** reviewer personas, each with
its own lens and its own criteria:

| Persona | The remit |
| --- | --- |
| `methodology` | Are the methods sound and do the conclusions follow from the evidence? |
| `literature` | Is the work placed in the scholarship, and are its references honest? |
| `clarity` | Can the work be read, understood and reproduced by somebody else? |

The personas run as three SEPARATE jobs, so the queue's own
concurrency decides how many reviews run at the same time -- which
is what "in parallel" means for a queue.

The answer is **validated before it is stored**: a review that
does not carry a score for every criterion, or that carries a
score outside the 1-5 scale, is discarded. A review with a
missing criterion would make the weighted total a lie.

**Without an AI provider there is no reviewer**: the manuscript
waits, and the editors see that it is waiting. It is never lost.

### The editorial decision

The editors read every manuscript, decide on it (accept, request
revisions, reject) and publish it. The permission that makes
somebody an editor is `review-research`
(`App\Enums\UserPermission::ReviewResearch`), and it is granted
by the `admin` role -- a custom role may hold it too.

The decision and its note are part of the published transparency
record: a reader sees not only WHAT the reviewers said but what
the editors DID about it.

---

## 4. The published record (radical review transparency)

Beneath every accepted article the engine publishes:

- the **citations** with their verification state (which of them
  resolve, and which of them do not);
- the **AI peer review reports** -- every persona's report, the
  model that wrote it, the rubric it was scored against, the
  scores and the actionable feedback;
- the **revision history** (v1, v2, v3, ...) with the author's
  own notes about what changed;
- the **AI-authorship disclosure**;
- the **license** (CC-BY 4.0 by default) and the **DOI**.

None of it is behind a login. An accepted article is free for the
world to read, and so is the record of how it got there.

---

## 5. The indexing

### Google Scholar and Highwire Press

The `citation_*` family (which the Highwire Press tags ARE) and
the `dc.*` (Dublin Core) family are rendered **on the server** by
`resources/views/components/seo-meta.blade.php`, out of the
`citations` key of `Seo::forResearchArticle()`. A crawler does
not run JavaScript, so metadata that only appears in the browser
is metadata nobody reads.

The structured data is a schema.org `ScholarlyArticle` with the
`isAccessibleForFree` flag and the `citation` list.

### OAI-PMH

`GET /research/oai` implements the verbs a harvester needs:
`Identify`, `ListMetadataFormats`, `ListSets`, `ListIdentifiers`,
`ListRecords` and `GetRecord`. The metadata format is `oai_dc`
(the Dublin Core one), which every harvester understands.

The endpoint is PUBLIC (it is a harvesting API and a harvester
has no session), so it lives OUTSIDE the `auth` middleware
group. An unknown verb is answered with the protocol's
`badVerb` code rather than an HTTP error -- a harvester expects
a protocol answer.

### The sitemap and the search

The published articles are in the sitemap's `research` part
(`App\Support\Sitemap`), and they are indexed for the search
through Scout (`ResearchManuscript` implements `Searchable`,
the collection schema lives in `config/scout.php`). The
database fallback is the same pattern the rest of the platform
uses (`App\Support\SearchEngine::researchArticles()`).

---

## 6. Running your own journal

Everything a journal needs is in the `.env`:

```dotenv
# The masthead
RESEARCH_JOURNAL_NAME=Iqra Open Research
RESEARCH_JOURNAL_NAME_NATIVE=اقرأ للأبحاث المفتوحة
RESEARCH_JOURNAL_ABBREVIATION=IQR
RESEARCH_JOURNAL_ISSN=
RESEARCH_JOURNAL_EISSN=
RESEARCH_JOURNAL_PUBLISHER=
RESEARCH_JOURNAL_EDITOR=
RESEARCH_JOURNAL_CONTACT=editor@example.com
RESEARCH_JOURNAL_DOI_PREFIX=10.5555/iqra

# The AI that writes the reviews (bring your own key).
# Any OpenAI-compatible endpoint works: OpenAI, OpenRouter,
# Together, Groq, Ollama, vLLM, llama.cpp...
RESEARCH_AI_DRIVER=openai-compatible
RESEARCH_AI_BASE_URL=https://api.openai.com/v1
RESEARCH_AI_API_KEY=sk-...
RESEARCH_AI_MODEL=gpt-4o-mini

# The scholarly APIs (free, no key -- but a `mailto` makes you
# a polite caller, and polite callers are answered faster).
RESEARCH_OPENALEX_MAILTO=editor@example.com
RESEARCH_CROSSREF_MAILTO=editor@example.com

# The harvesting endpoint
RESEARCH_OAI_ENABLED=true
RESEARCH_OAI_REPOSITORY_NAME=My University Repository
```

**The tracks and their rubrics** live in `config/research.php`
(the `disciplines` block). Each track carries its own criteria
and their weights, so a computer-science reviewer scores against
the criteria that matter there.

**The editor** is an account that holds the `review-research`
permission:

```bash
php artisan role:assign editor@example.com admin
```

---

## 7. The stack: what was adapted, and why

The engine is written for the stack this repository already runs
on. The comparison with the reference stack:

| Reference stack | What this repository uses | Why |
| --- | --- | --- |
| Redis + Laravel Horizon | The ordinary `ShouldQueue` jobs (`App\Jobs\Research\*`) | The jobs are plain Laravel jobs, so they run on ANY queue connection -- set `QUEUE_CONNECTION=redis` and they run on Redis, and Horizon (which manages the Redis driver) works with them unchanged. The application does not depend on Horizon, so a deployment that has no Redis is not broken by it. |
| PostgreSQL + pgvector | SQLite-compatible migrations + `App\Support\Research\Similarity` (a portable PHP trigram Jaccard) | The application's default database is SQLite (`AGENTS.md` forbids switching it away). The similarity comparison runs in PHP over the stored text, so it works on every driver. A deployment that runs PostgreSQL can swap the implementation for a vector search without changing anything else. |
| Meilisearch | Scout + Typesense (the platform's own search engine) with the database fallback | The application already searches through Typesense (`config/scout.php`); the research articles are a collection there like every other content type. |
| `prism-php` / `openai-php` | `App\Support\Research\Ai\OpenAiCompatibleClient` (the `Http` facade) | An OpenAI-COMPATIBLE endpoint is the de-facto standard of the self-hosted model world, so one small client covers OpenAI, the gateways and a local model -- and no new dependency is needed. The contract (`AiClientInterface`) is the seam: a deployment that prefers another SDK binds its own client in a service provider. |
| ORCID OAuth | The public ORCID record (`/v3.0/{orcid}/person`) | The engine needs to know that an ORCID iD exists and that the name behind it matches the name the author typed -- the public record answers exactly that, without an OAuth dance. |

---

## 8. The authorization

`App\Policies\ResearchManuscriptPolicy` is the only place that
reads the permission. Three kinds of viewer:

- the **AUTHOR**: may see the manuscript at every stage, edit it
  while it is editable, revise it when the editors ask for
  changes, and withdraw it.
- the **EDITORS** (the `review-research` permission): may read
  every manuscript, decide on it and publish it.
- **EVERYBODY ELSE**: a published article, and nothing else. An
  unpublished manuscript is a **404**, not a 403 -- the existence
  of the manuscript must not leak.

The pages follow the same rule: a published article is public, an
unpublished one is visible to its author and to the editors.

---

## 9. Coverage

| File | What it pins |
| --- | --- |
| `tests/Feature/Research/CitationVerificationTest.php` | The four citation outcomes, the unreachable API, the DOI inside the raw text |
| `tests/Feature/Research/PeerReviewTest.php` | The three personas, the model and the rubric, the discarded answers, the queue's ordering |
| `tests/Feature/Research/ManuscriptSubmissionTest.php` | The submission, the first version, the validation, the ORCID check, the disclosure, the revision |
| `tests/Feature/Research/TransparencyTest.php` | The published record, the indexing tags, the structured data, the visibility |
| `tests/Feature/Research/EditorialTest.php` | The queue, the decision, the publication, the permissions |
| `tests/Feature/Research/OaiPmhTest.php` | The six verbs, the Dublin Core metadata, the protocol error |
| `tests/Feature/Policies/ResearchManuscriptPolicyTest.php` | Every ability of the policy |
