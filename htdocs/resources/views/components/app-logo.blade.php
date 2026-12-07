@props([
    'sidebar' => false,
])

{{-- The brand mark for the in-app header and sidebar.

     The mark is the full-colour Paxianism dove, so the accent-coloured
     square that used to sit behind the (monochrome, `fill-current`)
     Laravel SVG has been dropped -- a dark or white tile behind a
     colourful bird read as a smudge rather than a logo.

     The size is `size-6` to match the `h-6` box the Flux brand
     stubs wrap the logo in (the wrapper is `overflow-hidden`, so an
     oversized image would be clipped). --}}
@if($sidebar)
    <flux:sidebar.brand  {{ $attributes }}>
        <x-slot name="logo" class="flex aspect-square size-6 items-center justify-center">
            <x-app-logo-icon class="size-6 object-contain" />
        </x-slot>
    </flux:sidebar.brand>
@else
    <flux:brand  {{ $attributes }}>
        <x-slot name="logo" class="flex aspect-square size-6 items-center justify-center">
            <x-app-logo-icon class="size-6 object-contain" />
        </x-slot>
    </flux:brand>
@endif
