{{-- The SUBMISSION DETAIL (`/research/submissions/{id}`).

     The author's view of one manuscript: its state, the citations
     with their verification state, the reviews that were written
     about it, and -- when the editors asked for changes -- the
     form that files the revision.

     The revision is a NEW VERSION, never an edit in place: the
     manuscript's text is frozen while it is under review, and the
     revision history is published with the accepted article. --}}
<div class="mx-auto w-full max-w-[1240px] space-y-6">
    <header class="space-y-3">
        <a
            href="{{ route('research.submissions') }}"
            wire:navigate
            class="inline-flex items-center gap-1.5 text-sm text-zinc-600 hover:underline dark:text-zinc-400"
            data-test="research-back-to-submissions"
        >
            <flux:icon.arrow-left class="h-4 w-4" />
            {{ __('Your submissions') }}
        </a>

        <div class="flex flex-wrap items-start justify-between gap-3">
            <h1 class="text-2xl font-semibold sm:text-3xl" data-test="research-submission-show-title">
                {{ $manuscript->title }}
            </h1>

            <span
                class="shrink-0 rounded-full px-2.5 py-1 text-xs font-medium @if ($manuscript->state->value === 'published') bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200 @elseif ($manuscript->state->value === 'rejected') bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-200 @elseif ($manuscript->state->value === 'revision_requested') bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200 @else bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200 @endif"
                data-test="research-submission-show-state"
            >
                {{ $manuscript->state->label() }}
            </span>
        </div>
    </header>

    {{-- The editors' decision, when there is one. --}}
    @if ($manuscript->decision !== null)
        <div
            class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-800"
            data-test="research-submission-decision"
        >
            <h2 class="text-sm font-semibold text-zinc-800 dark:text-zinc-100">
                {{ $manuscript->decision->label() }}
            </h2>

            @if (filled($manuscript->decision_note))
                <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
                    {{ $manuscript->decision_note }}
                </p>
            @endif
        </div>
    @endif

    {{-- The revision form. It is open only when the editors asked
         for changes. --}}
    @if ($canRevise)
        <div class="rounded-lg border border-amber-300 bg-amber-50 p-4 dark:border-amber-900 dark:bg-amber-950/30" data-test="research-revision-section">
            @if ($showRevisionForm)
                <form wire:submit="saveRevision" class="space-y-4">
                    <h2 class="flex items-center gap-1.5 text-sm font-semibold text-amber-900 dark:text-amber-100">
                        <flux:icon.pencil-square class="h-4 w-4" />
                        {{ __('File a revision') }}
                    </h2>

                    <div class="space-y-1">
                        <label for="research-revision-title" class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">
                            {{ __('Title') }}
                        </label>
                        <input
                            id="research-revision-title"
                            type="text"
                            wire:model="revisionTitle"
                            required
                            class="w-full rounded-md border border-zinc-300 px-3 py-1.5 text-sm dark:border-zinc-700 dark:bg-zinc-900"
                            data-test="research-revision-title-input"
                        >
                        @error('title') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="space-y-1">
                        <label for="research-revision-abstract" class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">
                            {{ __('Abstract') }}
                        </label>
                        <textarea
                            id="research-revision-abstract"
                            wire:model="revisionAbstract"
                            rows="5"
                            required
                            class="w-full rounded-md border border-zinc-300 px-3 py-1.5 text-sm dark:border-zinc-700 dark:bg-zinc-900"
                            data-test="research-revision-abstract-input"
                        ></textarea>
                        @error('abstract') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="space-y-1">
                        <label for="research-revision-body" class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">
                            {{ __('The article') }}
                        </label>
                        <textarea
                            id="research-revision-body"
                            wire:model="revisionBody"
                            rows="16"
                            required
                            class="w-full rounded-md border border-zinc-300 px-3 py-1.5 font-mono text-sm dark:border-zinc-700 dark:bg-zinc-900"
                            data-test="research-revision-body-input"
                        ></textarea>
                        @error('bodyMarkdown') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="space-y-1">
                        <label for="research-revision-note" class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">
                            {{ __('What changed') }}
                        </label>
                        <textarea
                            id="research-revision-note"
                            wire:model="revisionNote"
                            rows="3"
                            required
                            placeholder="{{ __('The reviewers asked for a stronger control; a control group was added.') }}"
                            class="w-full rounded-md border border-zinc-300 px-3 py-1.5 text-sm dark:border-zinc-700 dark:bg-zinc-900"
                            data-test="research-revision-note-input"
                        ></textarea>
                        @error('changeNote') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex flex-wrap gap-3">
                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            class="inline-flex items-center gap-1.5 rounded-md bg-rose-600 px-3.5 py-2 text-sm font-semibold text-white transition hover:bg-rose-700 disabled:opacity-50"
                            data-test="research-revision-save"
                        >
                            <flux:icon.check class="h-4 w-4" />
                            {{ __('Send the revision') }}
                        </button>

                        <button
                            type="button"
                            wire:click="closeRevisionForm"
                            class="inline-flex items-center gap-1.5 rounded-md border border-zinc-300 px-3.5 py-2 text-sm font-medium hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                            data-test="research-revision-cancel"
                        >
                            <flux:icon.x-mark class="h-4 w-4" />
                            {{ __('Cancel') }}
                        </button>
                    </div>
                </form>
            @else
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="text-sm text-amber-900 dark:text-amber-100" data-test="research-revision-prompt">
                        {{ __('The editors asked for changes. Send them a revision -- it is published with the article.') }}
                    </p>

                    <button
                        type="button"
                        wire:click="openRevisionForm"
                        class="inline-flex items-center gap-1.5 rounded-md bg-amber-600 px-3.5 py-2 text-sm font-semibold text-white transition hover:bg-amber-700"
                        data-test="research-revision-open"
                    >
                        <flux:icon.pencil-square class="h-4 w-4" />
                        {{ __('Write the revision') }}
                    </button>
                </div>
            @endif
        </div>
    @endif

    {{-- The reviews. --}}
    @if ($manuscript->reviews->isNotEmpty())
        <section class="space-y-3">
            <x-section-heading icon="shield-check">
                {{ __('The reviews') }}
            </x-section-heading>

            @foreach ($manuscript->reviews as $review)
                <div class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-800" data-test="research-submission-review-{{ $review->persona->value }}">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <h3 class="flex items-center gap-1.5 font-semibold text-zinc-800 dark:text-zinc-100">
                            <flux:icon :icon="$review->persona->icon()" class="h-4 w-4" />
                            {{ $review->persona->label() }}
                        </h3>
                        <span class="font-mono text-sm text-zinc-500 dark:text-zinc-400">
                            {{ number_format($review->overall_score, 1) }}/5
                        </span>
                    </div>

                    <p class="mt-2 text-sm text-zinc-700 dark:text-zinc-300">{{ $review->summary }}</p>

                    @if (filled($review->weaknesses))
                        <div class="mt-3">
                            <h4 class="text-xs font-semibold text-zinc-700 dark:text-zinc-300">{{ __('What to fix') }}</h4>
                            <ul class="mt-1 list-disc space-y-1 pl-5 text-sm text-zinc-600 dark:text-zinc-400">
                                @foreach ($review->weaknesses as $weakness)
                                    <li>{{ $weakness }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>
            @endforeach
        </section>
    @endif

    {{-- The citations and their verification. --}}
    <section class="space-y-3">
        <x-section-heading icon="link">
            {{ __('References') }}
        </x-section-heading>

        @if ($citations === [])
            <p class="text-sm text-zinc-600 dark:text-zinc-400" data-test="research-submission-citations-none">
                {{ __('This manuscript lists no references.') }}
            </p>
        @else
            <ol class="space-y-2" data-test="research-submission-citations-list">
                @foreach ($citations as $index => $citation)
                    <li class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-800" data-test="research-submission-citation-{{ $index }}">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <p class="min-w-0 flex-1 text-sm text-zinc-700 dark:text-zinc-300">
                                {{ $citation['raw'] ?: ($citation['title'] ?: __('(no text)')) }}
                            </p>

                            <span
                                class="shrink-0 rounded-full px-2 py-0.5 text-xs font-medium @if ($citation['status']->value === 'verified') bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200 @elseif ($citation['status']->value === 'mismatch') bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200 @elseif ($citation['status']->value === 'not_found') bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-200 @else bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200 @endif"
                                data-test="research-submission-citation-status"
                            >
                                {{ $citation['status']->label() }}
                            </span>
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif
    </section>

    {{-- The versions. --}}
    @if ($manuscript->versions->isNotEmpty())
        <section class="space-y-3">
            <x-section-heading icon="arrow-path">
                {{ __('The versions') }}
            </x-section-heading>

            <ol class="space-y-2" data-test="research-submission-versions">
                @foreach ($manuscript->versions as $version)
                    <li class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-800">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="text-sm font-semibold text-zinc-800 dark:text-zinc-100">
                                {{ __('Version :number', ['number' => $version->version]) }}
                            </p>
                            <time class="text-xs text-zinc-500 dark:text-zinc-400" datetime="{{ $version->created_at?->toDateString() }}">
                                {{ $version->created_at?->toFormattedDateString() }}
                            </time>
                        </div>

                        @if (filled($version->change_note))
                            <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">{{ $version->change_note }}</p>
                        @endif
                    </li>
                @endforeach
            </ol>
        </section>
    @endif
</div>
