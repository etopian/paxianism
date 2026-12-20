{{-- One screenshot of the Features page (`/features`).

     A framed figure: the image inside a rounded card with a
     hairline border (so a light-mode screenshot still reads on
     the dark page -- the frame carries its own background), and
     an optional caption bar underneath.

     Props:
       src      the image URL (the screenshots live in
                `public/images/features/`)
       alt      the accessible name of the image
       width    the intrinsic width  (prevents the layout from
       height   the intrinsic height  shifting while the image
                lazy-loads)
       caption  optional -- the caption bar under the image
       test     optional -- the data-test marker of the figure

     Every image lazy-loads: the page carries ~30 screenshots and
     the visitor should not pay for the ones below the fold. --}}
@props([
    'src',
    'alt',
    'width',
    'height',
    'caption' => null,
    'test' => null,
])

<figure
    class="overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900"
    @if ($test) data-test="{{ $test }}" @endif
>
    <img
        src="{{ $src }}"
        alt="{{ $alt }}"
        width="{{ $width }}"
        height="{{ $height }}"
        loading="lazy"
        decoding="async"
        class="h-auto w-full"
    />

    @if ($caption)
        <figcaption class="border-t border-zinc-200 px-4 py-2.5 text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
            {{ $caption }}
        </figcaption>
    @endif
</figure>
