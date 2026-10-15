{{-- Public list of a user's articles at
     /u/{user:username}/articles. Renders a
     grid of ArticleCard partials. The list
     merges the user's authored articles and
     articles they've reposted, each tagged
     so the card can render an "Original by
     @username" badge on reposts. --}}

<div class="mx-auto w-full max-w-[1240px] space-y-6" data-test="articles-index">
    <header class="space-y-2">
        <h1 class="text-2xl font-semibold sm:text-3xl" data-test="articles-index-title">
            {{ $user->name }}'s articles
        </h1>
        <p class="text-sm text-zinc-500 dark:text-zinc-400">
            {{ $user->articles()->count() }} {{ \Illuminate\Support\Str::plural('article', $user->articles()->count()) }} authored
        </p>
    </header>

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
                href="{{ route('articles.index', ['user' => $user, 'filter' => $key]) }}"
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
                    {{ $user->name }} hasn't reposted any articles yet.
                @elseif ($this->filter === 'originals')
                    {{ $user->name }} hasn't published any articles yet.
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
