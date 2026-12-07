@props(['class' => 'h-4 w-4'])

{{-- The SHARE glyph: three nodes joined by two links.

     The app ships no icon library, so the artwork is inlined. The
     geometry is traced from the reference mark (512x512, kept as
     `resources/images/share-nodes-source.png`): two
     nodes on the right (top and bottom), one on the left, each a
     ring with an outer radius of 96 and an inner radius of 62
     (a 34 unit stroke), joined by two 34 unit links.

     The links stop at the MIDDLE of the ring band (79 units from
     each centre) instead of running centre to centre, so they
     never show inside the rings' holes -- and because the ends
     sit inside the band, the butt caps stay hidden under the
     ring.

     It is decorative: the accessible name comes from the
     button's text or its `aria-label` / `title`, never from the
     icon itself.

     Usage: <x-share-nodes-icon />            (h-4 w-4)
            <x-share-nodes-icon class="h-3.5 w-3.5" /> --}}
<svg
    {{ $attributes->merge(['class' => $class]) }}
    viewBox="0 0 512 512"
    fill="none"
    stroke="currentColor"
    stroke-width="34"
    aria-hidden="true"
>
    {{-- The two links, drawn first. --}}
    <path d="M183.7 216.5 327.3 135" />
    <path d="M183.7 294.5 327.3 376" />

    {{-- The three nodes. --}}
    <circle cx="396" cy="96" r="79" />
    <circle cx="115" cy="255.5" r="79" />
    <circle cx="396" cy="415" r="79" />
</svg>
