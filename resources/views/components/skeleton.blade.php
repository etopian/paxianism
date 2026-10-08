@props([
    'width' => 'w-full',
    'height' => 'h-4',
    'rounded' => 'rounded',
])

<span
    {{ $attributes->merge(['class' => "$width $height $rounded inline-block animate-pulse bg-zinc-200 dark:bg-zinc-800"]) }}
    aria-hidden="true"
></span>