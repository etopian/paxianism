<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Iqra Open Research
|--------------------------------------------------------------------------
|
| The settings of the scholarly publishing engine that ships with
| the application. Everything a self-hosted journal needs is here,
| and everything here is read from the environment -- so a NEW
| journal is a `.env` file and a restart, not a code change.
|
| The four blocks:
|
|   journal      -- the masthead: the name, the ISSN, the editor,
|                   the license the published articles carry.
|   disciplines  -- the tracks the journal runs. Each one carries
|                   the rubric its reviewers score against.
|   ai           -- the LLM the peer reviewers talk to. "Bring your
|                   own key": without a key the engine still runs
|                   (the citation verification does not need one),
|                   the peer review simply stays pending.
|   scholarly    -- the free scholarly APIs the citation verifier
|                   asks: OpenAlex, Crossref and ORCID.
|
*/

return [

    /*
    |--------------------------------------------------------------------------
    | The masthead
    |--------------------------------------------------------------------------
    |
    | The journal's name is the ONE thing every page shows, so it
    | lives in the environment: a journal that calls itself
    | "Iqra Open Research" in the config and "Journal of X" in the
    | `.env` is a deployment decision, not a code decision.
    |
    */

    'journal' => [
        'name' => env('RESEARCH_JOURNAL_NAME', 'Iqra Open Research'),
        'abbreviation' => env('RESEARCH_JOURNAL_ABBREVIATION', 'IQR'),
        // The name in Arabic -- the platform is bilingual and the
        // journal's own name is part of the masthead.
        'name_native' => env('RESEARCH_JOURNAL_NAME_NATIVE', 'اقرأ للأبحاث المفتوحة'),

        // The ISSN (print) and the e-ISSN (online). A journal
        // that has not been registered yet leaves them empty and
        // the masthead simply does not show them.
        'issn' => env('RESEARCH_JOURNAL_ISSN'),
        'eissn' => env('RESEARCH_JOURNAL_EISSN'),

        // The publisher and the editor-in-chief. Both are shown in
        // the masthead and travel into the OAI-PMH metadata.
        'publisher' => env('RESEARCH_JOURNAL_PUBLISHER', 'Paxianism'),
        'editor_in_chief' => env('RESEARCH_JOURNAL_EDITOR', 'The Editors'),
        'contact_email' => env('RESEARCH_JOURNAL_CONTACT', 'editor@paxianism.test'),

        // The DOI PREFIX the journal mints its DOIs under. A
        // journal that has registered a prefix with Crossref puts
        // it here ("10.5555" for a test prefix); without one the
        // engine still mints a resolvable-looking DOI from the
        // default prefix below.
        'doi_prefix' => env('RESEARCH_JOURNAL_DOI_PREFIX', '10.5555/iqra'),

        // The license every published article carries. The engine
        // publishes under CC-BY 4.0 (zero paywalls, the reader may
        // reuse everything), but the string is configurable so a
        // deployment can hold the articles under a different one.
        'license' => [
            'id' => 'cc-by-4.0',
            'name' => 'Creative Commons Attribution 4.0 International',
            'url' => 'https://creativecommons.org/licenses/by/4.0/',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | The disciplines (the tracks)
    |--------------------------------------------------------------------------
    |
    | A journal has a SCOPE, and the scope is a list of tracks. An
    | article is filed under one of them, and each track carries
    | its own REVIEW RUBRIC: the criteria its reviewers score the
    | article against, and the wording of the prompt they are given.
    |
    | The rubric is what makes the review reproducible: the scores
    | are meaningless without the criteria they were scored
    | against, so the rubric travels with the report and is
    | PUBLISHED with it (see "Radical review transparency" in
    | AGENTS.md).
    |
    | The weights are relative -- they are normalised before the
    | weighted score is computed, so a rubric may sum to anything.
    |
    */

    'disciplines' => [

        'general-science' => [
            'name' => 'General Science',
            'description' => 'Cross-disciplinary research that does not belong to a single field.',
            'rubric' => [
                'version' => 'general-science-1.0',
                'criteria' => [
                    [
                        'key' => 'methodology',
                        'label' => 'Methodological rigour',
                        'weight' => 3,
                        'description' => 'Are the methods appropriate, complete and correctly applied?',
                    ],
                    [
                        'key' => 'evidence',
                        'label' => 'Evidence and reasoning',
                        'weight' => 3,
                        'description' => 'Do the conclusions follow from the evidence presented?',
                    ],
                    [
                        'key' => 'originality',
                        'label' => 'Originality',
                        'weight' => 2,
                        'description' => 'Does the work contribute something the literature does not already hold?',
                    ],
                    [
                        'key' => 'clarity',
                        'label' => 'Clarity',
                        'weight' => 2,
                        'description' => 'Can a reader in the field follow the argument and reproduce the work?',
                    ],
                ],
            ],
        ],

        'life-sciences' => [
            'name' => 'Life Sciences',
            'description' => 'Biology, ecology, genetics and the study of living systems.',
            'rubric' => [
                'version' => 'life-sciences-1.0',
                'criteria' => [
                    [
                        'key' => 'methodology',
                        'label' => 'Methodological rigour',
                        'weight' => 3,
                        'description' => 'Are the biological methods sound, and are the controls and sample sizes adequate?',
                    ],
                    [
                        'key' => 'evidence',
                        'label' => 'Evidence and reasoning',
                        'weight' => 3,
                        'description' => 'Are the results supported by the data and interpreted without overreach?',
                    ],
                    [
                        'key' => 'ethics',
                        'label' => 'Ethics and organism welfare',
                        'weight' => 2,
                        'description' => 'Are ethical approvals, permits and organism welfare addressed?',
                    ],
                    [
                        'key' => 'clarity',
                        'label' => 'Clarity',
                        'weight' => 2,
                        'description' => 'Is the reporting complete enough to be reproduced?',
                    ],
                ],
            ],
        ],

        'computing' => [
            'name' => 'Computing and Data',
            'description' => 'Computer science, data engineering, machine learning and information systems.',
            'rubric' => [
                'version' => 'computing-1.0',
                'criteria' => [
                    [
                        'key' => 'methodology',
                        'label' => 'Methodological rigour',
                        'weight' => 3,
                        'description' => 'Is the experimental design sound, with appropriate baselines and ablations?',
                    ],
                    [
                        'key' => 'evidence',
                        'label' => 'Evidence and reasoning',
                        'weight' => 3,
                        'description' => 'Do the measurements support the claims, and are they reproducible?',
                    ],
                    [
                        'key' => 'reproducibility',
                        'label' => 'Reproducibility',
                        'weight' => 3,
                        'description' => 'Are the code, data and configuration available and documented?',
                    ],
                    [
                        'key' => 'clarity',
                        'label' => 'Clarity',
                        'weight' => 2,
                        'description' => 'Is the presentation precise enough to be replicated?',
                    ],
                ],
            ],
        ],

        'humanities' => [
            'name' => 'Humanities and Social Sciences',
            'description' => 'History, philosophy, linguistics, sociology, economics and the arts.',
            'rubric' => [
                'version' => 'humanities-1.0',
                'criteria' => [
                    [
                        'key' => 'argument',
                        'label' => 'Strength of the argument',
                        'weight' => 3,
                        'description' => 'Is the interpretation well supported by the primary and secondary sources used?',
                    ],
                    [
                        'key' => 'context',
                        'label' => 'Contextualisation',
                        'weight' => 3,
                        'description' => 'Is the work situated in the scholarship it responds to?',
                    ],
                    [
                        'key' => 'originality',
                        'label' => 'Originality',
                        'weight' => 2,
                        'description' => 'Does the work add something to the debate?',
                    ],
                    [
                        'key' => 'clarity',
                        'label' => 'Clarity',
                        'weight' => 2,
                        'description' => 'Is the argument structured so a reader can follow it?',
                    ],
                ],
            ],
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | The AI provider (bring your own key)
    |--------------------------------------------------------------------------
    |
    | The peer reviewers are LLM calls. The engine talks to any
    | OpenAI-COMPATIBLE chat-completions endpoint, so the key can
    | be for OpenAI itself, for a gateway (OpenRouter, Together),
    | or for a model running on the deployment's own machine
    | (Ollama, vLLM, llama.cpp).
    |
    | WITHOUT a key the engine still runs: the citation
    | verification does not need one, and the peer-review job
    | leaves the manuscript waiting for a reviewer instead of
    | failing.
    |
    | The contract the implementation fulfils is
    | `App\Support\Research\Ai\AiClientInterface`. The driver
    | below names the implementation; a deployment may name a
    | class of its own that fulfils the contract.
    |
    */

    'ai' => [
        // The driver: `openai-compatible` (the default),
        // `null` (no reviewer at all) or the class name of a
        // client of your own.
        'driver' => env('RESEARCH_AI_DRIVER', 'openai-compatible'),
        'base_url' => env('RESEARCH_AI_BASE_URL', 'https://api.openai.com/v1'),
        'api_key' => env('RESEARCH_AI_API_KEY'),
        'model' => env('RESEARCH_AI_MODEL', 'gpt-4o-mini'),
        'timeout' => (int) env('RESEARCH_AI_TIMEOUT', 90),

        // The reviewers are run ONE AT A TIME per job, but the
        // three personas of a single manuscript are dispatched as
        // three jobs -- so the queue's own concurrency decides
        // how many reviews run at the same time.
        'queue' => env('RESEARCH_AI_QUEUE', 'default'),

        // How many tokens a single review may use. A review is a
        // page of prose, not a book.
        'max_tokens' => (int) env('RESEARCH_AI_MAX_TOKENS', 2000),
    ],

    /*
    |--------------------------------------------------------------------------
    | The scholarly APIs
    |--------------------------------------------------------------------------
    |
    | The citation verifier asks three free, open APIs:
    |
    |   OpenAlex  -- the work graph. Answers "what is this DOI?"
    |               and "what work carries this title?".
    |   Crossref  -- the DOI registry. The authority on whether a
    |               DOI exists and what it points at.
    |   ORCID     -- the researcher identifier. Answers "who is
    |               this ORCID iD?".
    |
    | Every one of them asks for a `mailto` -- the polite pool.
    | A deployment that has an address of its own should set it:
    | the APIs answer a registered caller faster and more
    | reliably.
    |
    */

    'scholarly' => [

        'openalex' => [
            'base_url' => env('RESEARCH_OPENALEX_BASE_URL', 'https://api.openalex.org'),
            'mailto' => env('RESEARCH_OPENALEX_MAILTO', env('RESEARCH_JOURNAL_CONTACT')),
            'timeout' => (int) env('RESEARCH_OPENALEX_TIMEOUT', 15),
        ],

        'crossref' => [
            'base_url' => env('RESEARCH_CROSSREF_BASE_URL', 'https://api.crossref.org'),
            'mailto' => env('RESEARCH_CROSSREF_MAILTO', env('RESEARCH_JOURNAL_CONTACT')),
            'timeout' => (int) env('RESEARCH_CROSSREF_TIMEOUT', 15),
        ],

        'orcid' => [
            'base_url' => env('RESEARCH_ORCID_BASE_URL', 'https://pub.orcid.org/v3.0'),
            'timeout' => (int) env('RESEARCH_ORCID_TIMEOUT', 15),
        ],

        // How similar a submitted reference must be to the record
        // the API returned before it counts as VERIFIED. Below
        // this it is a MISMATCH -- the reference exists, but it
        // says something else (the classic hallucinated citation).
        'match_threshold' => (float) env('RESEARCH_CITATION_MATCH_THRESHOLD', 0.82),
    ],

    /*
    |--------------------------------------------------------------------------
    | The submission rules
    |--------------------------------------------------------------------------
    |
    | The limits the engine puts on a submission. They live here
    | so a deployment can loosen them without touching the code.
    |
    */

    'submission' => [
        'max_abstract_length' => (int) env('RESEARCH_MAX_ABSTRACT', 3000),
        'max_body_length' => (int) env('RESEARCH_MAX_BODY', 200000),
        'max_keywords' => (int) env('RESEARCH_MAX_KEYWORDS', 12),
        'max_references' => (int) env('RESEARCH_MAX_REFERENCES', 200),
        'max_authors' => (int) env('RESEARCH_MAX_AUTHORS', 20),

        // How many submissions an account may have open at the
        // same time. The limit is per account, not per article.
        'max_open_per_user' => (int) env('RESEARCH_MAX_OPEN_SUBMISSIONS', 5),

        // The rate limits (per account, per minute).
        'submit_rate_limit' => (int) env('RESEARCH_SUBMIT_RATE_LIMIT', 5),
        'revision_rate_limit' => (int) env('RESEARCH_REVISION_RATE_LIMIT', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | OAI-PMH
    |--------------------------------------------------------------------------
    |
    | The OAI-PMH endpoint is how a harvestER (OpenAIRE,
    | CORE, DOAJ, institutional repositories) collects the
    | published articles. It is PUBLIC and it is CACHED.
    |
    */

    'oai' => [
        'enabled' => (bool) env('RESEARCH_OAI_ENABLED', true),
        // The repository NAME -- it identifies the journal in
        // every harvested record.
        'repository_name' => env('RESEARCH_OAI_REPOSITORY_NAME', 'Paxianism Research Repository'),
        'base_url' => env('RESEARCH_OAI_BASE_URL', env('APP_URL', 'http://localhost')),
        'admin_email' => env('RESEARCH_OAI_ADMIN_EMAIL', env('RESEARCH_JOURNAL_CONTACT')),
        // The earliest datestamp the endpoint answers for. An
        // empty value means "the beginning of time".
        'earliest_datestamp' => env('RESEARCH_OAI_EARLIEST_DATESTAMP'),
        // How many records one ListRecords request may carry.
        'page_size' => (int) env('RESEARCH_OAI_PAGE_SIZE', 50),
        // The metadata formats the endpoint offers. The Dublin
        // Core one is the one every harvester understands.
        'formats' => [
            'oai_dc' => 'http://www.openarchives.org/OAI/2.0/oai_dc.xsd',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | The similarity check
    |--------------------------------------------------------------------------
    |
    | Before a submission enters the pipeline it is compared with
    | the published articles: an article that is very close to one
    | that is already published is flagged for the editors (a
    | duplicate, or a self-plagiarism).
    |
    | The comparison is PORTABLE: it runs in PHP over the stored
    | text, so it works on the SQLite the application ships with.
    | A deployment that runs PostgreSQL can swap the implementation
    | for a vector search without changing anything else.
    |
    */

    'similarity' => [
        // The share of the words two articles must have in common
        // before the submission is flagged.
        'threshold' => (float) env('RESEARCH_SIMILARITY_THRESHOLD', 0.75),
        // How many published articles the comparison walks.
        'window' => (int) env('RESEARCH_SIMILARITY_WINDOW', 200),
    ],

];
