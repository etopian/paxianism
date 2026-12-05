{{-- The user's tracks that are still being processed.

     A track row is created the moment the upload finishes; the
     background job fills in the waveform once ffmpeg has read the
     audio. Until then the track is hidden from every feed (the
     `processed` global scope), so this page is where the owner
     finds them.

     Every row links to the track's own page, which carries the
     "still processing" banner with the "Retry processing" button. --}}
<div class="mx-auto w-full max-w-[1240px] space-y-4">
    <header class="flex flex-wrap items-end justify-between gap-2">
        <div>
            <h1 class="text-2xl font-semibold">{{ __('Processing tracks') }}</h1>
            <p class="text-sm text-zinc-500 dark:text-zinc-400">
                {{ __('These uploads are still being processed in the background, so they are hidden from your profile and from the feeds until they are ready.') }}
            </p>
        </div>
    </header>

    @if ($this->tracks->isEmpty())
        <p
            class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
            data-test="library-processing-empty"
        >
            {{ __('Nothing is being processed. Every one of your tracks is ready.') }}
        </p>
    @else
        <div class="space-y-2" data-test="library-processing-list">
            @foreach ($this->tracks as $track)
                <div
                    class="flex items-center gap-3 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700"
                    wire:key="processing-track-{{ $track->id }}"
                    data-test="library-processing-row"
                >
                    <div class="h-12 w-12 shrink-0 overflow-hidden rounded bg-zinc-100 dark:bg-zinc-800">
                        @if ($track->cover_image_path)
                            <img
                                src="{{ \App\Support\StorageUrl::public($track->cover_image_path) }}"
                                alt=""
                                class="h-full w-full object-cover"
                            />
                        @else
                            <span class="flex h-full w-full items-center justify-center text-zinc-400">
                                <flux:icon.musical-note class="h-5 w-5" />
                            </span>
                        @endif
                    </div>

                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-zinc-900 dark:text-zinc-100" data-test="library-processing-title">
                            {{ $track->title }}
                        </p>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">
                            {{ __('Uploaded :time', ['time' => $track->created_at?->diffForHumans()]) }}
                            ·
                            {{ \App\Support\HumanFileSize::forHumans((int) $track->size_bytes) }}
                            ·
                            {{ $track->mime_type }}
                        </p>
                    </div>

                    <a
                        href="{{ route('tracks.show', ['persona' => $track->persona->slug, 'track' => $track->slug]) }}"
                        wire:navigate
                        class="shrink-0 rounded-md border border-zinc-200 px-2.5 py-1.5 text-xs font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800"
                        data-test="library-processing-open"
                    >
                        {{ __('Open') }}
                    </a>
                </div>
            @endforeach
        </div>

        <div class="mt-4">
            {{ $this->tracks->links() }}
        </div>
    @endif
</div>
