{{-- Single community post page. Stub for
     Phase 4-5 (full implementation adds
     comments + voting). --}}

<div class="mx-auto w-full max-w-3xl space-y-6" data-test="community-post-show">
    <header class="space-y-2">
        <a
            href="{{ route('communities.show', ['community' => $community->slug]) }}"
            class="text-sm text-zinc-500 hover:underline dark:text-zinc-400"
        >
            c/{{ $community->slug }}
        </a>
        <h1 class="text-2xl font-semibold sm:text-3xl" data-test="community-post-show-title">
            {{ $post->title ?? 'Untitled post' }}
        </h1>
    </header>

    <article class="rounded-lg border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-800">
        @if ($post->body && $post->kind === \App\Enums\CommunityPostKind::Text)
            <div class="prose dark:prose-invert max-w-none">
                {!! \Illuminate\Support\Str::markdown($post->body) !!}
            </div>
        @elseif ($post->kind === \App\Enums\CommunityPostKind::Link)
            <a
                href="{{ $post->link_url }}"
                target="_blank"
                rel="noopener noreferrer nofollow"
                class="break-all text-rose-500 hover:text-rose-600"
            >
                {{ $post->link_url }}
            </a>
        @endif
    </article>

    <section class="rounded-lg border border-dashed border-zinc-300 p-6 text-center dark:border-zinc-700" data-test="community-post-show-comments-placeholder">
        <p class="text-zinc-500 dark:text-zinc-400">Comments coming in Phase 5.</p>
    </section>
</div>
