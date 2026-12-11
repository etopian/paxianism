{{-- The track card's cover image -- the square artwork link
     that opens the track page.

     It is rendered TWICE by `x-track-card-soundcloud`, because
     one markup node cannot sit in two places: on the narrow
     screens (below `sm`, where the card is stacked) the cover
     stands to the LEFT of the play button inside the header row,
     from `sm` up it is the card-level artwork column on the
     left. One of the two copies is always display:none.

     The `sm`+ copy also carries the LIGHTBOX trigger: a small
     button in the corner of the artwork that opens the FULL cover
     in the overlay (see `x-lightbox`). It is a SIBLING of the
     link, not a child of it -- a button inside a link is not
     valid HTML -- and it sits over the artwork, so the artwork
     column carries `relative`.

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

{{-- The LIGHTBOX trigger: the full cover in an overlay. Only on
     the `sm`+ copy (the mobile one is a 80 px thumbnail in a
     header row -- there is nothing to enlarge), and only when the
     track HAS a cover (there is nothing to show otherwise). --}}
@if ($large && $track->coverLargeUrl() !== null)
    <button
        type="button"
        x-lightbox="{ url: @js($track->coverLargeUrl()), alt: @js($track->title) }"
        x-lightbox:group="covers"
        class="absolute right-2 top-2 rounded-md bg-black/50 p-1.5 text-white/80 opacity-70 transition hover:bg-black/70 hover:opacity-100 focus:opacity-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500"
        aria-label="{{ __('See the cover of :title in full size', ['title' => $track->title]) }}"
        title="{{ __('See the cover in full size') }}"
        data-test="track-card-cover-expand"
    >
        <flux:icon.arrows-pointing-out class="h-4 w-4" />
    </button>
@endif
