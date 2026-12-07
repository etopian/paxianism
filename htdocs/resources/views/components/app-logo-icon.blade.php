@props([
    'alt' => '',
])

{{-- The Paxianism dove mark.

     This used to be an inline SVG of the starter kit's Laravel
     logo, which was rendered with `fill-current` so it inherited
     the surrounding text colour. The replacement is a full-colour
     PNG, so the `fill-current` / `text-*` classes no longer apply
     -- the image carries its own colours and works on both the
     light and the dark surfaces.

     `public/images/paxianism-logo.png` is a 256x256 downscale of
     the 700x700 master (293 KB -> 48 KB). It is rendered at 24-36px
     in every call site, so 256px is more than enough for a 3x
     display.

     The `alt` attribute defaults to empty: every call site either
     sits next to the site name (which is exposed to screen
     readers separately) or is a decorative brand mark. Pass an
     explicit `alt` when the image is the only label for a link. --}}
<img
    src="{{ asset('images/paxianism-logo.png') }}"
    alt="{{ $alt }}"
    {{ $attributes }}
/>
