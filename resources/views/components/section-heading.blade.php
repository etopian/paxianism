@props([
    // A Flux icon name (`musical-note`, `users`, ...). The icon
    // sits to the LEFT of the label and is decorative.
    'icon' => null,
    // `gray` is the default (a dark gray, a shade darker than the
    // page); `red` is for the destructive sections (a "Danger
    // zone" must not look like everything else).
    'tone' => 'gray',
])

{{-- The SECTION HEADING.

     A dark gray bar with light text and an icon to the left: the
     heading of a page section (the track list of the front page,
     the results of a search, the comments of a track, the
     sections of the legal pages ...).

     The bar is a DARK GRAY, a shade darker than the page it sits
     on: `zinc-800` (#262626) on the light page, `#121212` on the
     dark one (whose background is `#191919`). It used to be the
     site's rose.

     It is a plain `<h2>`, so the heading hierarchy stays what it
     was -- only the presentation changed. Pass extra classes
     through the attributes when a heading needs something extra
     (`id`, `scroll-mt-4`, ...).

     The label goes in the slot; a count next to it reads better
     in `text-zinc-300`:

         <x-section-heading icon="musical-note">
             {{ __('Tracks') }}
             <span class="text-zinc-300">&middot; {{ $count }}</span>
         </x-section-heading>

     Usage: <x-section-heading icon="users">{{ __('Personas') }}</x-section-heading>
            <x-section-heading icon="exclamation-triangle" tone="red">…</x-section-heading> --}}

@php
    $tones = [
        'gray' => 'bg-zinc-800 text-white dark:bg-[#121212] dark:text-zinc-100',
        'red' => 'bg-red-700 text-white',
    ];
@endphp

<h2
    {{ $attributes->merge([
        'class' => 'flex items-center gap-2 rounded-lg px-3.5 py-2 text-sm font-semibold sm:text-base '.($tones[$tone] ?? $tones['rose']),
    ]) }}
>
    @if ($icon !== null)
        <flux:icon :icon="$icon" class="size-4 shrink-0" />
    @endif

    <span class="min-w-0">{{ $slot }}</span>
</h2>
