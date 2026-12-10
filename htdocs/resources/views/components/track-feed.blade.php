{{-- The feed of track cards -- the list the front page and
     the stream share.

     The cards are the SoundCloud-style ones
     (`<x-track-card-soundcloud>`), and the paginator is Livewire's
     (the `wire:click="gotoPage(...)"` navigation needs the
     Livewire component's context, which the component is rendered
     in).

     `@props`:
       - `tracks`   -- the paginator;
       - `heading`  -- the section heading;
       - `empty`    -- the empty state's line;
       - `prefix`   -- the `data-test` prefix of the block. --}}
@props(['tracks', 'heading', 'empty' => null, 'prefix' => 'stream'])

<section class="space-y-4">
    <header class="flex flex-wrap items-center justify-between gap-3">
        <x-section-heading icon="musical-note">
            {{ $heading }}
        </x-section-heading>
        <span class="text-sm text-zinc-500 dark:text-zinc-400">
            {{ $tracks->total() }} {{ __('tracks') }}
        </span>
    </header>

    @if ($tracks->isEmpty())
        <p
            class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
            data-test="{{ $prefix }}-empty"
        >
            {{ $empty ?? __('No tracks yet. Be the first to upload.') }}
        </p>
    @else
        <div
            class="space-y-2"
            data-test="{{ $prefix }}-grid"
            wire:loading.class="opacity-60"
            wire:target="gotoPage, nextPage, previousPage"
        >
            @foreach ($tracks as $track)
                <x-track-card-soundcloud :track="$track" />
            @endforeach
        </div>

        <div class="mt-6">
            {{ $tracks->links() }}
        </div>
    @endif
</section>
