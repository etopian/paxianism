{{-- The track card's cover image -- the square artwork link
     that opens the track page.

     It is rendered TWICE by `x-track-card-soundcloud`, because
     one markup node cannot sit in two places: on the narrow
     screens (below `sm`, where the card is stacked) the cover
     stands to the LEFT of the play button inside the header row,
     from `sm` up it is the card-level artwork column on the
     left. One of the two copies is always display:none.

     Props:
       $track      -- the track whose cover is shown
       $large      -- true for the sm+ column copy. That copy
                      FILLS the artwork column, which is a
                      SQUARE (154 px -- the height the content
                      column gives the card): the artwork is as
                      large as the card's height, it is square on
                      every card, and the waveform and the actions
                      stay to its right.
       $focusable  -- false for the mobile copy, which sits
                      inside an `aria-hidden` wrapper: a
                      focusable element inside one is an
                      accessibility violation, and the screen
                      reader already has the canonical link. --}}
@props([
    'track',
    'large' => false,
    'focusable' => true,
])

<a
    href="{{ route('tracks.show', ['persona' => $track->persona->slug, 'track' => $track->slug]) }}"
    wire:navigate
    draggable="true"
    @if (! $focusable) tabindex="-1" @endif
    class="sound__coverArt relative block h-20 w-20 shrink-0 overflow-hidden rounded bg-zinc-200 {{ $large ? 'sm:h-auto sm:w-full sm:aspect-square' : '' }} dark:bg-zinc-800"
    aria-label="{{ __('Open :title', ['title' => $track->title]) }}"
    data-test="track-card-soundcloud-cover"
>
    @if ($track->cover_image_path)
        <img
            src="{{ $track->coverThumbUrl() }}"
            alt="{{ $track->title }}"
            class="h-full w-full object-cover"
            loading="lazy"
        />
    @else
        <div class="flex h-full w-full items-center justify-center text-zinc-500 dark:text-zinc-400">
            <flux:icon.musical-note class="h-7 w-7 sm:h-10 sm:w-10" />
        </div>
    @endif
</a>
