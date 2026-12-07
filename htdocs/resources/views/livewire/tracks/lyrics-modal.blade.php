{{-- Modal: the lyrics of a track -- and, in compose mode, the
     editor the upload form uses to paste them.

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
     would not be attached yet when the first event arrives.

     COMPOSE MODE: the upload form dispatches
     `show-track-lyrics-compose` instead (there is no track yet
     to look up). The modal then shows an editor and hands the
     text back with the Livewire event `lyrics-composed`, which
     the upload form listens for. --}}

<flux:modal
    wire:model="open"
    focusable
    class="max-w-xl"
    x-on:show-track-lyrics.window="$wire.openLyrics($event.detail.id)"
    x-data="lyricsModal"
    x-on:show-track-lyrics-compose.window="openComposerFromEvent($event)"
    data-test="lyrics-modal"
>
    @if ($composing)
        {{-- The editor. Used by the upload form. --}}
        <div class="space-y-4">
            <div>
                <flux:heading size="lg">{{ __('Lyrics') }}</flux:heading>
                <flux:subheading>
                    {{ __('Paste the lyrics of your track. They are shown to everyone on the track page, and they are editable later in the "Edit track" modal.') }}
                </flux:subheading>
            </div>

            <flux:field>
                <flux:textarea
                    wire:model="draft"
                    rows="12"
                    maxlength="20000"
                    placeholder="{{ __('Paste the lyrics here. Line breaks are preserved.') }}"
                    class="font-mono text-sm"
                    data-test="lyrics-modal-editor"
                />
                <flux:description>
                    {{ __('Optional. Plain text, up to 20 000 characters.') }}
                </flux:description>
            </flux:field>

            <div class="flex justify-end gap-2">
                <flux:button icon="x-mark"
                    type="button"
                    variant="ghost"
                    x-on:click="$wire.close()"
                    data-test="lyrics-modal-cancel"
                >{{ __('Cancel') }}</flux:button>

                <flux:button icon="check"
                    type="button"
                    variant="primary"
                    x-on:click="$wire.applyLyrics()"
                    data-test="lyrics-modal-apply"
                >{{ __('Save lyrics') }}</flux:button>
            </div>
        </div>
    @elseif ($trackId !== null)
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
                <flux:button icon="x-mark"
                    type="button"
                    variant="filled"
                    x-on:click="$wire.close()"
                    data-test="lyrics-modal-close"
                >{{ __('Close') }}</flux:button>
            </div>
        </div>
    @endif
</flux:modal>
