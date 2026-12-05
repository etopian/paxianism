{{-- Public list of a user's articles at
     /p/{persona:slug}/articles. Renders a
     grid of ArticleCard partials. The list
     merges the user's authored articles and
     articles they've reposted, each tagged
     so the card can render an "Original by
     @username" badge on reposts. --}}

<div class="mx-auto w-full max-w-[1240px] space-y-6" data-test="articles-index">
    @if ($showHeader)
        <header class="flex items-start justify-between gap-4">
            <div class="space-y-2">
                <h1 class="text-2xl font-semibold sm:text-3xl" data-test="articles-index-title">
                    {{ $persona->name }}'s articles
                </h1>
                <p class="text-sm text-zinc-500 dark:text-zinc-400">
                    {{ $persona->articles()->count() }} {{ \Illuminate\Support\Str::plural('article', $persona->articles()->count()) }} authored
                </p>
            </div>

            {{-- "Write article" button. Only the
                 owner of the profile sees this --
                 it's a primary-rose call-to-action
                 in the top-right of the page header
                 so the create flow is one click
                 away from the articles tab. --}}
            @auth
                {{-- A manager of the persona whose role may
                     publish content. --}}
                @if (auth()->user() !== null && $persona->isManagedBy(auth()->user()))
                    <a
                        href="{{ route('articles.create') }}"
                        wire:navigate
                        class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-rose-500 px-4 py-1.5 text-sm font-medium text-white shadow hover:bg-rose-600"
                        data-test="articles-index-write-button"
                    >
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M12 5v14M5 12h14" />
                        </svg>
                        <span>{{ __('Write article') }}</span>
                    </a>
                @endif
            @endauth
        </header>
    @endif

    {{-- Filter pills. Each one is a
         regular `<a>` with the appropriate
         `?filter=` query string so the
         URL deep-links to the active
         tab. No Livewire roundtrip --
         this is a read-only view filter
         that just changes the query
         string. --}}
    <nav class="flex items-center gap-2" aria-label="{{ __('Article filters') }}" data-test="articles-filter">
        @php
            $filters = [
                'all' => 'All',
                'originals' => 'Originals',
                'reposts' => 'Reposts',
            ];
            $activeFilter = $this->filter;
        @endphp
        @foreach ($filters as $key => $label)
            <a
                href="{{ route('persona.show', ['persona' => $persona->slug, 'tab' => 'articles', 'filter' => $key]) }}"
                wire:navigate
                rel="nofollow"
                @class([
                    'inline-flex items-center rounded-full border px-3 py-1 text-xs font-medium transition',
                    'border-rose-500 bg-rose-500 text-white' => $activeFilter === $key,
                    'border-zinc-200 bg-white text-zinc-700 hover:border-zinc-300 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200' => $activeFilter !== $key,
                ])
                data-test="articles-filter-pill"
                data-filter="{{ $key }}"
            >
                {{ $label }}
            </a>
        @endforeach
    </nav>

    @if ($this->items()->isEmpty())
        <div class="rounded-lg border border-dashed border-zinc-200 p-8 text-center dark:border-zinc-700" data-test="articles-empty">
            <p class="text-sm text-zinc-500 dark:text-zinc-400">
                @if ($this->filter === 'reposts')
                    {{ $persona->name }} hasn't reposted any articles yet.
                @elseif ($this->filter === 'originals')
                    {{ $persona->name }} hasn't published any articles yet.
                @else
                    No articles yet.
                @endif
            </p>
        </div>
    @else
        <div class="space-y-3" data-test="articles-grid">
            @foreach ($this->items() as $item)
                <x-article-card
                    :article="$item->article"
                    :original-author="$item->originalAuthor"
                    :reposted-by="$item->repostedBy"
                    :viewer-has-reposted="$this->viewerRepostedMap[$item->article->id] ?? false"
                />
            @endforeach
        </div>

        <div class="mt-6">
            {{ $this->items()->links() }}
        </div>
    @endif
</div>
