<div>
    <article class="mx-auto max-w-3xl space-y-4">
        <header class="space-y-1">
            <h1 class="text-2xl font-semibold">{{ $track->title }}</h1>
            @if ($track->description)
                <p class="text-zinc-600 dark:text-zinc-400">{{ $track->description }}</p>
            @endif
            <p class="text-sm text-zinc-500 dark:text-zinc-500">
                {{ __('Uploaded by') }}
                <a href="/u/{{ $track->user->username }}" class="underline" wire:navigate>{{ $track->user->name }}</a>
                · {{ $track->created_at->diffForHumans() }}
                · {{ __(':count plays', ['count' => $track->plays_count]) }}
                · {{ __(':count likes', ['count' => $track->likes_count]) }}
            </p>
        </header>

        <section class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
            @if ($track->isProcessed())
                <p class="text-sm text-zinc-500 dark:text-zinc-400">
                    {{ __('Processed. Duration: :seconds.', ['seconds' => number_format(($track->duration_ms ?? 0) / 1000, 2)]) }}
                </p>
                {{-- WaveSurfer.js preview strip lands in Phase 3. --}}
            @else
                <p class="text-sm text-amber-600 dark:text-amber-400">
                    {{ __('Audio is being processed. Refresh this page in a few seconds.') }}
                </p>
            @endif
        </section>

        {{-- The audio player element and the streaming endpoint land in
             Phase 3. For now this page exists only so the post-upload
             redirect has somewhere to land. --}}
    </article>
</div>