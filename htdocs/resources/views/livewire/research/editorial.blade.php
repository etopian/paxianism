{{-- The EDITORIAL QUEUE (`/research/editorial`).

     The editors' desk: every manuscript in the pipeline, what
     state it stands in, and what the pipeline has found so far
     (the citations that do not resolve, the reviewers' scores).

     The decision modal is the one mutation of the desk -- and it
     re-checks the permission on the SERVER (the button being
     visible is not the check). --}}
<div class="mx-auto w-full max-w-[1240px] space-y-6">
    <header class="space-y-1">
        <h1 class="text-2xl font-semibold sm:text-3xl" data-test="research-editorial-title">
            {{ __('Editorial queue') }}
        </h1>
        <p class="text-sm text-zinc-500 dark:text-zinc-400">
            {{ __('Every manuscript in the pipeline, and what the checks and the reviewers have found.') }}
        </p>
    </header>

    {{-- The filters. The state travels in the URL, so a filtered
         queue can be shared. --}}
    <nav class="flex flex-wrap items-center gap-2" aria-label="{{ __('Manuscript states') }}" data-test="research-editorial-filters">
        <button
            type="button"
            wire:click="setState('')"
            @if ($state === '') aria-current="true" @endif
            class="inline-flex items-center gap-1.5 rounded-md border px-3 py-1.5 text-sm font-medium transition @if ($state === '') border-rose-500 bg-rose-50 text-rose-700 dark:border-rose-500 dark:bg-rose-950/40 dark:text-rose-200 @else border-zinc-200 text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800 @endif"
            data-test="research-editorial-filter-all"
        >
            <flux:icon.squares-2x2 class="h-4 w-4" />
            {{ __('All') }}
        </button>

        @foreach (\App\Enums\Research\ManuscriptStatus::cases() as $status)
            @if ($status->value !== 'published' && $status->value !== 'draft')
                <button
                    type="button"
                    wire:click="setState('{{ $status->value }}')"
                    @if ($state === $status->value) aria-current="true" @endif
                    class="inline-flex items-center gap-1.5 rounded-md border px-3 py-1.5 text-sm font-medium transition @if ($state === $status->value) border-rose-500 bg-rose-50 text-rose-700 dark:border-rose-500 dark:bg-rose-950/40 dark:text-rose-200 @else border-zinc-200 text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800 @endif"
                    data-test="research-editorial-filter-{{ $status->value }}"
                >
                    <flux:icon.document-text class="h-4 w-4" />
                    {{ $status->label() }}
                </button>
            @endif
        @endforeach
    </nav>

    @if ($manuscripts->isEmpty())
        <p
            class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
            data-test="research-editorial-empty"
        >
            {{ __('The queue is empty.') }}
        </p>
    @else
        <div class="space-y-3" data-test="research-editorial-list">
            @foreach ($manuscripts as $manuscript)
                <article class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-800" data-test="research-editorial-card">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0 flex-1 space-y-1">
                            <h2 class="text-base font-semibold" data-test="research-editorial-title-cell">
                                {{ $manuscript->title }}
                            </h2>

                            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $disciplines[$manuscript->discipline]['name'] ?? $manuscript->discipline }}
                                ·
                                {{ $manuscript->user?->name }}
                                ·
                                {{ __('Version :number', ['number' => $manuscript->versions->count()]) }}
                            </p>
                        </div>

                        <span
                            class="shrink-0 rounded-full px-2.5 py-1 text-xs font-medium @if ($manuscript->state->value === 'rejected') bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-200 @elseif ($manuscript->state->value === 'accepted') bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200 @elseif ($manuscript->state->value === 'revision_requested') bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200 @else bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200 @endif"
                            data-test="research-editorial-state"
                        >
                            {{ $manuscript->state->label() }}
                        </span>
                    </div>

                    {{-- What the pipeline found. --}}
                    <dl class="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-xs text-zinc-500 dark:text-zinc-400">
                        <div class="flex gap-1">
                            <dt>{{ __('References') }}:</dt>
                            <dd class="inline-flex items-center gap-1" data-test="research-editorial-citations">
                                @if ($manuscript->citations_verified_at !== null)
                                    <flux:icon.check-circle class="h-3.5 w-3.5" />
                                    {{ __('checked') }}
                                @else
                                    <flux:icon.clock class="h-3.5 w-3.5" />
                                    {{ __('pending') }}
                                @endif
                            </dd>
                        </div>
                        <div class="flex gap-1">
                            <dt>{{ __('Reviews') }}:</dt>
                            <dd class="inline-flex items-center gap-1" data-test="research-editorial-reviews">
                                @if ($manuscript->reviews_completed_at !== null)
                                    <flux:icon.check-circle class="h-3.5 w-3.5" />
                                    {{ $manuscript->averageScore() }}/5
                                @else
                                    <flux:icon.clock class="h-3.5 w-3.5" />
                                    {{ $manuscript->reviews->count() }}/3
                                @endif
                            </dd>
                        </div>
                        @if ($manuscript->problemCitations() !== [])
                            <div class="flex gap-1">
                                <dt>{{ __('Unverified') }}:</dt>
                                <dd class="text-amber-600 dark:text-amber-400" data-test="research-editorial-problems">
                                    {{ count($manuscript->problemCitations()) }}
                                </dd>
                            </div>
                        @endif
                    </dl>

                    @if ($manuscript->similarity_score !== null && $manuscript->similarity_score >= (float) config('research.similarity.threshold'))
                        <p class="mt-2 text-xs text-amber-700 dark:text-amber-300" data-test="research-editorial-similarity">
                            {{ __('This manuscript is close to a published article (:score).', ['score' => number_format($manuscript->similarity_score * 100, 0).'%']) }}
                        </p>
                    @endif

                    <div class="mt-3 flex flex-wrap gap-3 text-sm">
                        @unless ($manuscript->isPublished())
                            <button
                                type="button"
                                wire:click="openDecision({{ $manuscript->id }})"
                                class="inline-flex items-center gap-1.5 rounded-md border border-zinc-300 px-2.5 py-1 text-xs font-medium hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                                data-test="research-editorial-decide"
                            >
                                <flux:icon.pencil-square class="h-3.5 w-3.5" />
                                {{ __('Decide') }}
                            </button>
                        @endunless

                        @if ($manuscript->state->value === 'accepted')
                            <button
                                type="button"
                                wire:click="publish({{ $manuscript->id }})"
                                class="inline-flex items-center gap-1.5 rounded-md bg-emerald-600 px-2.5 py-1 text-xs font-semibold text-white transition hover:bg-emerald-700"
                                data-test="research-editorial-publish"
                            >
                                <flux:icon.check-badge class="h-3.5 w-3.5" />
                                {{ __('Publish') }}
                            </button>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>

        <div class="mt-6">
            {{ $manuscripts->links() }}
        </div>
    @endif

    {{-- The decision modal. --}}
    @if ($decidingManuscript !== null)
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
            role="dialog"
            aria-modal="true"
            aria-label="{{ __('Record the decision') }}"
            data-test="research-decision-modal"
        >
            <div class="w-full max-w-lg rounded-lg bg-white p-5 shadow-xl dark:bg-zinc-900">
                <h2 class="text-base font-semibold text-zinc-900 dark:text-zinc-100">
                    {{ __('Record the decision') }}
                </h2>

                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400" data-test="research-decision-modal-title">
                    {{ $decidingManuscript->title }}
                </p>

                <div class="mt-4 space-y-4">
                    <div class="space-y-1">
                        <label for="research-decision" class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">
                            {{ __('The decision') }}
                        </label>
                        <select
                            id="research-decision"
                            wire:model="decision"
                            class="w-full rounded-md border border-zinc-300 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800"
                            data-test="research-decision-select"
                        >
                            @foreach (\App\Enums\Research\EditorialDecision::cases() as $option)
                                <option value="{{ $option->value }}">{{ $option->label() }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="space-y-1">
                        <label for="research-decision-note" class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">
                            {{ __('The note to the author') }}
                        </label>
                        <textarea
                            id="research-decision-note"
                            wire:model="decisionNote"
                            rows="5"
                            maxlength="5000"
                            class="w-full rounded-md border border-zinc-300 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800"
                            data-test="research-decision-note"
                        ></textarea>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">
                            {{ __('The decision and the note are published with the article.') }}
                        </p>
                    </div>
                </div>

                <div class="mt-5 flex flex-wrap justify-end gap-3">
                    <button
                        type="button"
                        wire:click="closeDecision"
                        class="inline-flex items-center gap-1.5 rounded-md border border-zinc-300 px-3.5 py-2 text-sm font-medium hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                        data-test="research-decision-cancel"
                    >
                        <flux:icon.x-mark class="h-4 w-4" />
                        {{ __('Cancel') }}
                    </button>

                    <button
                        type="button"
                        wire:click="recordDecision"
                        class="inline-flex items-center gap-1.5 rounded-md bg-rose-600 px-3.5 py-2 text-sm font-semibold text-white transition hover:bg-rose-700"
                        data-test="research-decision-save"
                    >
                        <flux:icon.check class="h-4 w-4" />
                        {{ __('Record the decision') }}
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
