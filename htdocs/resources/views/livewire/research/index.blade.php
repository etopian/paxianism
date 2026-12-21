{{-- The RESEARCH JOURNAL index (`/research`).

     The masthead of the scholarly publishing engine: the name of
     the journal, its scope, the tracks it runs, and the articles
     it has published.

     The filter (the track) is a set of buttons -- the state
     travels in the URL, so a filtered list can be shared, and the
     button is client state that changes the query string, so a
     link would do a full page load for nothing. Every button
     carries an icon. --}}
<div class="mx-auto w-full max-w-[1240px] space-y-6">
    {{-- The masthead. --}}
    <header
        class="rounded-xl border border-zinc-200 bg-gradient-to-br from-violet-900 via-violet-800 to-rose-900 p-6 text-white sm:p-8 dark:border-zinc-800"
        data-test="research-masthead"
    >
        <p class="text-sm font-medium uppercase tracking-wider text-violet-200">
            {{ __('Open access · AI reviewed') }}
        </p>

        <h1 class="mt-2 text-2xl font-semibold sm:text-3xl" data-test="research-journal-name">
            {{ config('research.journal.name') }}
        </h1>

        @if (filled(config('research.journal.name_native')))
            <p class="mt-1 text-lg text-violet-100" dir="rtl" data-test="research-journal-name-native">
                {{ config('research.journal.name_native') }}
            </p>
        @endif

        <p class="mt-3 max-w-3xl text-sm leading-relaxed text-violet-100" data-test="research-journal-about">
            {{ __('Every published article is free to read, cite and build upon under the :license license. The citations are verified against OpenAlex and Crossref, the manuscript is reviewed by three independent AI reviewers, and the whole review record is published beneath the article.', ['license' => config('research.journal.license.name')]) }}
        </p>

        <dl class="mt-5 flex flex-wrap gap-x-8 gap-y-3 text-sm">
            <div>
                <dt class="text-violet-300">{{ __('Articles') }}</dt>
                <dd class="text-lg font-semibold" data-test="research-article-count">
                    {{ $articleCount }}
                </dd>
            </div>

            @if (filled(config('research.journal.issn')))
                <div>
                    <dt class="text-violet-300">{{ __('ISSN') }}</dt>
                    <dd class="font-mono" data-test="research-journal-issn">
                        {{ config('research.journal.issn') }}
                    </dd>
                </div>
            @endif

            @if (filled(config('research.journal.editor_in_chief')))
                <div>
                    <dt class="text-violet-300">{{ __('Editor-in-chief') }}</dt>
                    <dd data-test="research-journal-editor">
                        {{ config('research.journal.editor_in_chief') }}
                    </dd>
                </div>
            @endif
        </dl>

        <div class="mt-6 flex flex-wrap gap-3">
            <a
                href="{{ route('research.submit') }}"
                wire:navigate
                class="inline-flex items-center gap-1.5 rounded-md bg-white px-3.5 py-2 text-sm font-semibold text-violet-900 transition hover:bg-violet-50"
                data-test="research-submit-cta"
            >
                <flux:icon.paper-airplane class="h-4 w-4" />
                {{ __('Submit a manuscript') }}
            </a>

            <a
                href="{{ route('research.submissions') }}"
                wire:navigate
                class="inline-flex items-center gap-1.5 rounded-md border border-white/40 px-3.5 py-2 text-sm font-semibold text-white transition hover:bg-white/10"
                data-test="research-my-submissions-cta"
            >
                <flux:icon.document-text class="h-4 w-4" />
                {{ __('Your submissions') }}
            </a>
        </div>
    </header>

    {{-- The search box. The query travels in the URL, so a
         search can be shared and reloaded. --}}
    <div class="relative">
        <label for="research-search" class="sr-only">
            {{ __('Search the articles') }}
        </label>
        <flux:icon.magnifying-glass class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-zinc-400" />
        <input
            id="research-search"
            type="search"
            wire:model.live.debounce.300ms="query"
            placeholder="{{ __('Search the articles') }}"
            class="w-full rounded-md border border-zinc-300 py-2 pl-9 pr-3 text-sm dark:border-zinc-700 dark:bg-zinc-900"
            data-test="research-search-input"
        >
    </div>

    {{-- The tracks. Each one is a filter for the list below. --}}
    <nav class="flex flex-wrap items-center gap-2" aria-label="{{ __('Research tracks') }}" data-test="research-disciplines">
        <button
            type="button"
            wire:click="setDiscipline('')"
            @if ($discipline === '') aria-current="true" @endif
            class="inline-flex items-center gap-1.5 rounded-md border px-3 py-1.5 text-sm font-medium transition @if ($discipline === '') border-rose-500 bg-rose-50 text-rose-700 dark:border-rose-500 dark:bg-rose-950/40 dark:text-rose-200 @else border-zinc-200 text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800 @endif"
            data-test="research-discipline-all"
        >
            <flux:icon.squares-2x2 class="h-4 w-4" />
            {{ __('All tracks') }}
        </button>

        @foreach ($disciplines as $key => $track)
            <button
                type="button"
                wire:click="setDiscipline('{{ $key }}')"
                @if ($discipline === $key) aria-current="true" @endif
                class="inline-flex items-center gap-1.5 rounded-md border px-3 py-1.5 text-sm font-medium transition @if ($discipline === $key) border-rose-500 bg-rose-50 text-rose-700 dark:border-rose-500 dark:bg-rose-950/40 dark:text-rose-200 @else border-zinc-200 text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800 @endif"
                data-test="research-discipline-{{ $key }}"
                title="{{ $track['description'] }}"
            >
                <flux:icon.beaker class="h-4 w-4" />
                {{ $track['name'] }}
            </button>
        @endforeach
    </nav>

    {{-- The articles. --}}
    @if ($articles->isEmpty())
        <p
            class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
            data-test="research-articles-empty"
        >
            @if ($isSearching)
                {{ __('No article matches that search.') }}
            @else
                {{ __('No article has been published yet. Check back soon.') }}
            @endif
        </p>
    @else
        <div
            class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"
            data-test="research-articles-grid"
            wire:loading.class="opacity-60"
            wire:target="gotoPage, nextPage, previousPage, setDiscipline"
        >
            @foreach ($articles as $article)
                <article
                    class="flex flex-col gap-3 rounded-lg border border-zinc-200 bg-white p-4 transition hover:border-zinc-300 dark:border-zinc-800 dark:bg-zinc-900 dark:hover:border-zinc-700"
                    data-test="research-article-card"
                >
                    <div class="flex items-start justify-between gap-2">
                        <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-xs font-medium text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200">
                            {{ $disciplines[$article->discipline]['name'] ?? $article->discipline }}
                        </span>

                        @if ($article->published_at)
                            <time class="text-xs text-zinc-500 dark:text-zinc-400" datetime="{{ $article->published_at->toDateString() }}">
                                {{ $article->published_at->toFormattedDateString() }}
                            </time>
                        @endif
                    </div>

                    <h2 class="text-base font-semibold leading-snug">
                        <a
                            href="{{ route('research.show', ['manuscript' => $article->slug]) }}"
                            wire:navigate
                            class="hover:underline"
                            data-test="research-article-title"
                        >
                            {{ $article->title }}
                        </a>
                    </h2>

                    <p class="text-sm text-zinc-600 dark:text-zinc-400" data-test="research-article-excerpt">
                        {{ $article->excerpt() }}
                    </p>

                    <p class="text-xs text-zinc-500 dark:text-zinc-400" data-test="research-article-authors">
                        {{ implode(' · ', $article->authorNames()) }}
                    </p>
                </article>
            @endforeach
        </div>

        @if (! $isSearching)
            <div class="mt-6">
                {{ $articles->links() }}
            </div>
        @endif
    @endif
</div>
