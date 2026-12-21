{{-- The SUBMISSIONS of the signed-in account (`/research/submissions`).

     The account's own workbench: every manuscript it submitted,
     with the state it stands in and how far the pipeline has come
     (the citations verified? the reviews written?). --}}
<div class="mx-auto w-full max-w-[1240px] space-y-6">
    <header class="flex flex-wrap items-start justify-between gap-4">
        <div class="space-y-1">
            <h1 class="text-2xl font-semibold sm:text-3xl" data-test="research-submissions-title">
                {{ __('Your submissions') }}
            </h1>
            <p class="text-sm text-zinc-500 dark:text-zinc-400">
                {{ __('Every manuscript you submitted, and how far it has come.') }}
            </p>
        </div>

        <a
            href="{{ route('research.submit') }}"
            wire:navigate
            class="inline-flex items-center gap-1.5 rounded-md bg-rose-600 px-3.5 py-2 text-sm font-semibold text-white transition hover:bg-rose-700"
            data-test="research-submit-cta"
        >
            <flux:icon.paper-airplane class="h-4 w-4" />
            {{ __('Submit a manuscript') }}
        </a>
    </header>

    @if ($manuscripts->isEmpty())
        <p
            class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
            data-test="research-submissions-empty"
        >
            {{ __('You have not submitted a manuscript yet.') }}
        </p>
    @else
        <div class="space-y-3" data-test="research-submissions-list">
            @foreach ($manuscripts as $manuscript)
                <article
                    class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-800"
                    data-test="research-submission-card"
                >
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0 flex-1 space-y-1">
                            <h2 class="text-base font-semibold">
                                <a
                                    href="{{ route('research.submissions.show', ['manuscript' => $manuscript->slug]) }}"
                                    wire:navigate
                                    class="hover:underline"
                                    data-test="research-submission-title"
                                >
                                    {{ $manuscript->title }}
                                </a>
                            </h2>

                            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $disciplines[$manuscript->discipline]['name'] ?? $manuscript->discipline }}
                                ·
                                {{ __('Version :number', ['number' => $manuscript->versions->count()]) }}
                            </p>
                        </div>

                        <span
                            class="shrink-0 rounded-full px-2.5 py-1 text-xs font-medium @if ($manuscript->state->value === 'published') bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200 @elseif ($manuscript->state->value === 'rejected') bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-200 @elseif ($manuscript->state->value === 'revision_requested') bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200 @else bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200 @endif"
                            data-test="research-submission-state"
                        >
                            {{ $manuscript->state->label() }}
                        </span>
                    </div>

                    {{-- How far the pipeline has come. The three steps
                         are visible: the references were checked,
                         the reviewers wrote their reports, the
                         editors decided. --}}
                    <ul class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-zinc-500 dark:text-zinc-400">
                        {{-- The PROP form of the icon, NOT the dynamic
                             component name: the Blaze resolver
                             resolves `<flux:icon.{{ ... }}>` to ITSELF
                             and the view recurses until it aborts. --}}
                        <li class="inline-flex items-center gap-1" data-test="research-pipeline-citations">
                            <flux:icon :icon="$manuscript->citations_verified_at !== null ? 'check-circle' : 'clock'" class="h-3.5 w-3.5" />
                            {{ __('References checked') }}
                        </li>
                        <li class="inline-flex items-center gap-1" data-test="research-pipeline-reviews">
                            <flux:icon :icon="$manuscript->reviews_completed_at !== null ? 'check-circle' : 'clock'" class="h-3.5 w-3.5" />
                            {{ __('Reviews written') }}
                        </li>
                        <li class="inline-flex items-center gap-1" data-test="research-pipeline-decision">
                            <flux:icon :icon="$manuscript->decided_at !== null ? 'check-circle' : 'clock'" class="h-3.5 w-3.5" />
                            {{ __('Decision') }}
                        </li>
                    </ul>

                    @if ($manuscript->problemCitations() !== [])
                        <p class="mt-2 text-xs text-amber-700 dark:text-amber-300" data-test="research-submission-citation-problems">
                            {{ trans_choice(':count reference could not be verified.', ':count references could not be verified.', count($manuscript->problemCitations()), ['count' => count($manuscript->problemCitations())]) }}
                        </p>
                    @endif

                    <div class="mt-3 flex flex-wrap gap-3 text-sm">
                        <a
                            href="{{ route('research.submissions.show', ['manuscript' => $manuscript->slug]) }}"
                            wire:navigate
                            class="inline-flex items-center gap-1.5 text-zinc-700 hover:underline dark:text-zinc-300"
                            data-test="research-submission-open"
                        >
                            <flux:icon.eye class="h-4 w-4" />
                            {{ __('Open') }}
                        </a>

                        @if ($manuscript->isPublished())
                            <a
                                href="{{ route('research.show', ['manuscript' => $manuscript->slug]) }}"
                                wire:navigate
                                class="inline-flex items-center gap-1.5 text-zinc-700 hover:underline dark:text-zinc-300"
                                data-test="research-submission-published-link"
                            >
                                <flux:icon.book-open class="h-4 w-4" />
                                {{ __('Read the published article') }}
                            </a>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>

        <div class="mt-6">
            {{ $manuscripts->links() }}
        </div>
    @endif
</div>
