{{-- The published RESEARCH ARTICLE (`/research/articles/{slug}`).

     The page is the promise of the engine made visible. Beneath
     the article itself it shows:

       - the CITATIONS with their verification state;
       - the AI PEER REVIEW REPORTS -- every persona's report,
         the model that wrote it, the rubric it was scored
         against, the scores and the actionable feedback;
       - the REVISION HISTORY (v1, v2, v3, ...) with the
         author's own notes about what changed;
       - the AI-AUTHORSHIP DISCLOSURE;
       - the license and the DOI.

     None of it is behind a login: an accepted article is free
     for the world to read, and so is the record of how it got
     there. --}}
<div class="mx-auto w-full max-w-[1240px] space-y-8">
    <article class="space-y-6">
        {{-- The masthead of the article. --}}
        <header class="space-y-4">
            <div class="flex flex-wrap items-center gap-2 text-sm">
                <a
                    href="{{ route('research.index') }}"
                    wire:navigate
                    class="inline-flex items-center gap-1.5 text-zinc-600 hover:underline dark:text-zinc-400"
                    data-test="research-back-to-index"
                >
                    <flux:icon.arrow-left class="h-4 w-4" />
                    {{ config('research.journal.name') }}
                </a>
            </div>

            <h1 class="text-2xl font-semibold sm:text-3xl" data-test="research-article-title">
                {{ $manuscript->title }}
            </h1>

            <p class="text-sm text-zinc-600 dark:text-zinc-400" data-test="research-article-authors">
                {{ implode(' · ', $manuscript->authorNames()) }}
            </p>

            <dl class="flex flex-wrap gap-x-6 gap-y-2 text-sm">
                @if ($manuscript->published_at)
                    <div class="flex items-center gap-1.5">
                        <flux:icon.calendar-days class="h-4 w-4 text-zinc-400" />
                        <dt class="sr-only">{{ __('Published') }}</dt>
                        <dd>
                            <time datetime="{{ $manuscript->published_at->toDateString() }}" data-test="research-article-date">
                                {{ $manuscript->published_at->toFormattedDateString() }}
                            </time>
                        </dd>
                    </div>
                @endif

                @if (filled($manuscript->doi))
                    <div class="flex items-center gap-1.5">
                        <flux:icon.hashtag class="h-4 w-4 text-zinc-400" />
                        <dt class="sr-only">{{ __('DOI') }}</dt>
                        <dd>
                            <a
                                href="https://doi.org/{{ $manuscript->doi }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="font-mono hover:underline"
                                data-test="research-article-doi"
                            >
                                {{ $manuscript->doi }}
                            </a>
                        </dd>
                    </div>
                @endif

                <div class="flex items-center gap-1.5">
                    <flux:icon.tag class="h-4 w-4 text-zinc-400" />
                    <dt class="sr-only">{{ __('Track') }}</dt>
                    <dd data-test="research-article-discipline">
                        {{ app(\App\Support\Research\ResearchRubrics::class)->disciplineName($manuscript->discipline) }}
                    </dd>
                </div>
            </dl>

            {{-- The license. The article is free: that is the
                 point of it. --}}
            <div
                class="flex flex-wrap items-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-sm text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-100"
                data-test="research-license"
            >
                <flux:icon.check-badge class="h-4 w-4 shrink-0" />
                <span>
                    {{ __('Published under the :license license -- free to read, cite and build upon.', ['license' => config('research.journal.license.name')]) }}
                </span>
                <a
                    href="{{ config('research.journal.license.url') }}"
                    target="_blank"
                    rel="noopener noreferrer license"
                    class="font-medium underline"
                >
                    {{ __('Read the license') }}
                </a>
            </div>
        </header>

        {{-- The abstract. --}}
        <section class="space-y-2">
            <x-section-heading icon="document-text">
                {{ __('Abstract') }}
            </x-section-heading>

            <p class="whitespace-pre-line text-sm leading-relaxed text-zinc-700 dark:text-zinc-300" data-test="research-article-abstract">
                {{ $manuscript->abstract }}
            </p>
        </section>

        {{-- The body. It is the SANITIZED html the markdown
             renderer produced (see `App\Support\MarkdownRenderer`),
             so it is echoed with `{!! !!}`. --}}
        <section class="space-y-2">
            <x-section-heading icon="book-open">
                {{ __('The article') }}
            </x-section-heading>

            <div
                class="prose prose-zinc max-w-none dark:prose-invert"
                data-test="research-article-body"
            >
                {!! $manuscript->body_html !!}
            </div>
        </section>
    </article>

    {{-- ---------------------------------------------------------------
         THE TRANSPARENCY RECORD. Everything below is published with
         the article -- that is the promise of the engine.
         --------------------------------------------------------------- --}}

    {{-- The AI-authorship disclosure. --}}
    <section class="space-y-3" data-test="research-disclosure-section">
        <x-section-heading icon="sparkles">
            {{ __('AI authorship disclosure') }}
        </x-section-heading>

        @if ($disclosure['used'])
            <div class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-800">
                <p class="text-sm font-medium text-zinc-800 dark:text-zinc-100" data-test="research-disclosure-summary">
                    {{ \App\Support\Research\ResearchDisclosures::summary($manuscript->ai_disclosure) }}
                </p>

                @if ($disclosure['tools'] !== [])
                    <ul class="mt-3 space-y-1.5" data-test="research-disclosure-tools">
                        @foreach ($disclosure['tools'] as $tool)
                            <li class="flex flex-wrap items-center gap-2 text-sm text-zinc-600 dark:text-zinc-400">
                                <flux:icon.cpu-chip class="h-4 w-4 shrink-0" />
                                <span class="font-medium text-zinc-800 dark:text-zinc-100">{{ $tool['name'] }}</span>
                                @if (filled($tool['version']))
                                    <span class="text-xs">{{ $tool['version'] }}</span>
                                @endif
                                <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-xs dark:bg-zinc-800">
                                    {{ \App\Support\Research\ResearchDisclosures::purposeLabel($tool['purpose']) }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if (filled($disclosure['statement']))
                    <p class="mt-3 border-t border-zinc-200 pt-3 text-sm text-zinc-600 dark:border-zinc-400 dark:border-zinc-800" data-test="research-disclosure-statement">
                        {{ $disclosure['statement'] }}
                    </p>
                @endif
            </div>
        @else
            <p class="text-sm text-zinc-600 dark:text-zinc-400" data-test="research-disclosure-none">
                {{ __('No AI tools were used in the preparation of this manuscript.') }}
            </p>
        @endif
    </section>

    {{-- The AI peer review reports. --}}
    <section class="space-y-3" data-test="research-reviews-section">
        <x-section-heading icon="shield-check">
            {{ __('Peer review') }}
        </x-section-heading>

        @if ($publishedReviews->isEmpty())
            <p class="text-sm text-zinc-600 dark:text-zinc-400" data-test="research-reviews-none">
                {{ __('No peer review report was published with this article.') }}
            </p>
        @else
            <p class="text-sm text-zinc-600 dark:text-zinc-400" data-test="research-reviews-intro">
                {{ __('This article was reviewed by :count independent AI reviewers. Every report, the model that wrote it and the rubric it was scored against are published here in full.', ['count' => $publishedReviews->count()]) }}
            </p>

            @foreach ($publishedReviews as $review)
                <div
                    class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-800"
                    data-test="research-review-{{ $review->persona->value }}"
                >
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="flex items-center gap-2">
                            {{-- The PROP form of the icon, NOT the
                                 dynamic component name: the Blaze
                                 resolver resolves `<flux:icon.{{ ... }}>`
                                 to ITSELF and the view recurses
                                 until it aborts. --}}
                            <flux:icon :icon="$review->persona->icon()" class="h-5 w-5 text-zinc-400" />
                            <div>
                                <h3 class="font-semibold text-zinc-900 dark:text-zinc-100">
                                    {{ $review->persona->label() }}
                                </h3>
                                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ $review->persona->remit() }}
                                </p>
                            </div>
                        </div>

                        <div class="text-right">
                            <p class="text-lg font-semibold" data-test="research-review-score">
                                {{ number_format($review->overall_score, 1) }}<span class="text-sm font-normal text-zinc-500">/5</span>
                            </p>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400" data-test="research-review-recommendation">
                                {{ $review->recommendation }}
                            </p>
                        </div>
                    </div>

                    {{-- The rubric and the model: a score without the
                         criteria it was measured against means
                         nothing, so both travel with the report. --}}
                    <dl class="mt-3 flex flex-wrap gap-x-6 gap-y-1 text-xs text-zinc-500 dark:text-zinc-400">
                        <div class="flex gap-1">
                            <dt>{{ __('Model') }}:</dt>
                            <dd class="font-mono" data-test="research-review-model">{{ $review->model }}</dd>
                        </div>
                        <div class="flex gap-1">
                            <dt>{{ __('Rubric') }}:</dt>
                            <dd class="font-mono" data-test="research-review-rubric">{{ $review->rubric_version }}</dd>
                        </div>
                        <div class="flex gap-1">
                            <dt>{{ __('Version') }}:</dt>
                            <dd data-test="research-review-version">v{{ $review->version?->version }}</dd>
                        </div>
                    </dl>

                    <p class="mt-3 text-sm leading-relaxed text-zinc-700 dark:text-zinc-300" data-test="research-review-summary">
                        {{ $review->summary }}
                    </p>

                    {{-- The scores, criterion by criterion. --}}
                    <dl class="mt-4 space-y-2" data-test="research-review-criteria">
                        @foreach ($review->criteria() as $criterion)
                            <div>
                                <div class="flex items-center justify-between gap-3 text-sm">
                                    <dt class="text-zinc-700 dark:text-zinc-300">
                                        {{ $criterion['label'] }}
                                        <span class="text-xs text-zinc-500">({{ $criterion['weight'] }})</span>
                                    </dt>
                                    <dd class="font-mono text-zinc-600 dark:text-zinc-400">
                                        {{ $criterion['score'] ?? '—' }}/{{ $criterion['max'] }}
                                    </dd>
                                </div>
                                <div class="mt-1 h-1.5 w-full overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-800">
                                    <div
                                        class="h-full rounded-full bg-rose-500"
                                        style="width: {{ (($criterion['score'] ?? 0) / $criterion['max']) * 100 }}%"
                                    ></div>
                                </div>
                                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ $criterion['description'] }}
                                </p>
                            </div>
                        @endforeach
                    </dl>

                    @foreach ([
                        ['key' => 'strengths', 'label' => __('Strengths'), 'icon' => 'check-circle'],
                        ['key' => 'weaknesses', 'label' => __('Weaknesses'), 'icon' => 'exclamation-triangle'],
                        ['key' => 'questions', 'label' => __('Questions for the authors'), 'icon' => 'chat-bubble-left-right'],
                    ] as $section)
                        @if (filled($review->{$section['key']}))
                            <div class="mt-4">
                                <h4 class="flex items-center gap-1.5 text-sm font-semibold text-zinc-800 dark:text-zinc-100">
                                    <flux:icon :icon="$section['icon']" class="h-4 w-4" />
                                    {{ $section['label'] }}
                                </h4>
                                <ul class="mt-1.5 list-disc space-y-1 pl-5 text-sm text-zinc-600 dark:text-zinc-400">
                                    @foreach ($review->{$section['key']} as $item)
                                        <li>{{ $item }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    @endforeach
                </div>
            @endforeach
        @endif
    </section>

    {{-- The citations and their verification. --}}
    <section class="space-y-3" data-test="research-citations-section">
        <x-section-heading icon="link">
            {{ __('References') }}
        </x-section-heading>

        @if ($citations === [])
            <p class="text-sm text-zinc-600 dark:text-zinc-400" data-test="research-citations-none">
                {{ __('This article lists no references.') }}
            </p>
        @else
            <p class="text-sm text-zinc-600 dark:text-zinc-400" data-test="research-citations-intro">
                {{ __('Every reference was checked against OpenAlex and Crossref before the review began. A reference that resolves to a different work is marked as a mismatch.') }}
            </p>

            <ol class="space-y-2" data-test="research-citations-list">
                @foreach ($citations as $index => $citation)
                    <li class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-800" data-test="research-citation-{{ $index }}">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <p class="min-w-0 flex-1 text-sm text-zinc-700 dark:text-zinc-300">
                                @if (filled($citation['raw']))
                                    {{ $citation['raw'] }}
                                @else
                                    {{ $citation['title'] ?: __('(no text)') }}
                                @endif
                            </p>

                            <span
                                class="shrink-0 rounded-full px-2 py-0.5 text-xs font-medium @if ($citation['status']->value === 'verified') bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200 @elseif ($citation['status']->value === 'mismatch') bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200 @elseif ($citation['status']->value === 'not_found') bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-200 @else bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200 @endif"
                                data-test="research-citation-status"
                            >
                                {{ $citation['status']->label() }}
                            </span>
                        </div>

                        @if ($citation['status']->value === 'mismatch' && filled($citation['resolved_title']))
                            <p class="mt-2 text-xs text-amber-700 dark:text-amber-300" data-test="research-citation-mismatch">
                                {{ __('The record found under this reference is: :title', ['title' => $citation['resolved_title']]) }}
                            </p>
                        @endif

                        @if (filled($citation['note']) && $citation['status']->isProblem())
                            <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $citation['note'] }}
                            </p>
                        @endif
                    </li>
                @endforeach
            </ol>
        @endif
    </section>

    {{-- The revision history. --}}
    @if ($manuscript->versions->isNotEmpty())
        <section class="space-y-3" data-test="research-versions-section">
            <x-section-heading icon="arrow-path">
                {{ __('Revision history') }}
            </x-section-heading>

            <p class="text-sm text-zinc-600 dark:text-zinc-400" data-test="research-versions-intro">
                {{ __('The manuscript was submitted :count times. Every version is published here, with the author\'s own note about what changed.', ['count' => $manuscript->versions->count()]) }}
            </p>

            <ol class="space-y-2" data-test="research-versions-list">
                @foreach ($manuscript->versions as $version)
                    <li class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-800" data-test="research-version-{{ $version->version }}">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="text-sm font-semibold text-zinc-800 dark:text-zinc-100">
                                {{ __('Version :number', ['number' => $version->version]) }}
                            </p>
                            <time class="text-xs text-zinc-500 dark:text-zinc-400" datetime="{{ $version->created_at?->toDateString() }}">
                                {{ $version->created_at?->toFormattedDateString() }}
                            </time>
                        </div>

                        <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                            {{ $version->title }}
                        </p>

                        @if (filled($version->change_note))
                            <p class="mt-2 border-l-2 border-rose-300 pl-3 text-sm text-zinc-600 dark:text-zinc-400" data-test="research-version-note">
                                {{ $version->change_note }}
                            </p>
                        @endif
                    </li>
                @endforeach
            </ol>
        </section>
    @endif
</div>
