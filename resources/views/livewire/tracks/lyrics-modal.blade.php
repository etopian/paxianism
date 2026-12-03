{{-- Modal: the lyrics of a track.

     Mounted at the bottom of `layouts/app/header.blade.php` and
     `layouts/landing.blade.php` as a top-level
     `<livewire:tracks.lyrics-modal />`, so the "Lyrics" button
     on the track page AND the one on any track card can open it
     from anywhere.

     The opener dispatches a `show-track-lyrics` window event
     with the track id; the Alpine listener below calls
     `openLyrics()` on this component.

     It is an Alpine listener and NOT a Livewire `#[On]`
     listener on purpose: Livewire v4 only catches events that
     carry Livewire's own marker, so a plain
     `window.dispatchEvent(new CustomEvent(...))` would never
     reach a `#[On]` handler.

     The `x-on` sits on the `<flux:modal>` element itself (the
     wrapper), because the modal's CONTENT is only rendered
     once a track is loaded -- a listener inside the content
     would not be attached yet when the first event arrives. --}}

<flux:modal
    wire:model="open"
    focusable
    class="max-w-xl"
    x-on:show-track-lyrics.window="$wire.openLyrics($event.detail.id)"
    data-test="lyrics-modal"
>
    @if ($trackId !== null)
        <div class="space-y-4">
            <div>
                <flux:heading size="lg">{{ __('Lyrics') }}</flux:heading>
                <flux:subheading>
                    {{ $trackTitle }}
                    @if ($trackArtist !== null)
                        · {{ $trackArtist }}
                    @endif
                </flux:subheading>
            </div>

            @if ($lyrics !== null && trim($lyrics) !== '')
                <div
                    class="max-h-96 overflow-y-auto whitespace-pre-line rounded-lg border border-zinc-200 bg-zinc-50 p-4 text-sm leading-relaxed text-zinc-700 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                    data-test="lyrics-modal-text"
                >{{ $lyrics }}</div>
            @else
                <p
                    class="rounded-lg border border-dashed border-zinc-200 p-6 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
                    data-test="lyrics-modal-empty"
                >
                    {{ __('No lyrics for this track yet.') }}
                </p>
            @endif

            <div class="flex justify-end">
                <flux:button
                    type="button"
                    variant="filled"
                    x-on:click="$wire.close()"
                    data-test="lyrics-modal-close"
                >{{ __('Close') }}</flux:button>
            </div>
        </div>
    @endif
</flux:modal>
