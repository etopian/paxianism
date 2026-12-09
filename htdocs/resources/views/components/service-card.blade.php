{{-- Service card. Renders in the services
     directory (`/services`), the
     persona's services tab and the
     search results as a row showing:

     - Title, linking to the service page.
     - The persona that offers it.
     - The excerpt (summary, or the body
       text).
     - A "Draft" badge for a private
       service (managers only see those).
     - An "Edit" link when $editUrl is
       passed (the managers).

     Click target: the title (and the
     excerpt block) link to the service
     read view. --}}

@php
    $serviceUrl = route('services.show', [
        'persona' => $service->persona->slug,
        'service' => $service->slug,
    ]);
@endphp

<article
    class="flex flex-col gap-3 rounded-lg border border-zinc-200 p-3 transition hover:border-zinc-300 hover:bg-zinc-50 sm:p-4 dark:border-zinc-700 dark:hover:border-zinc-600 dark:hover:bg-zinc-800/50"
    data-test="service-card"
    data-service-id="{{ $service->id }}"
>
    <header class="space-y-1">
        <div class="flex flex-wrap items-center gap-2">
            <a
                href="{{ $serviceUrl }}"
                wire:navigate
                class="block text-base font-semibold text-zinc-900 hover:underline sm:text-lg dark:text-zinc-100"
                data-test="service-card-title"
            >
                {{ $service->title }}
            </a>
            @if (! $service->is_public)
                <span
                    class="inline-flex items-center rounded-full border border-amber-300 bg-amber-50 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-amber-800 dark:border-amber-700 dark:bg-amber-950/60 dark:text-amber-200"
                    data-test="service-card-draft"
                >
                    {{ __('Draft') }}
                </span>
            @endif
        </div>
        <p class="flex flex-wrap items-center gap-x-1 text-xs text-zinc-500 dark:text-zinc-400">
            {{ __('Offered by') }}
            <a
                href="{{ route('persona.show', ['persona' => $service->persona->slug]) }}"
                wire:navigate
                class="font-medium text-zinc-700 hover:underline dark:text-zinc-200"
                data-test="service-card-persona"
            >{{ $service->persona->name }}</a>
            @if ($service->location)
                <span aria-hidden="true" class="mx-1">·</span>
                <span
                    class="inline-flex items-center gap-1"
                    data-test="service-card-location"
                >
                    <flux:icon.map-pin class="h-3 w-3" />
                    {{ $service->location }}
                </span>
            @endif
        </p>
    </header>

    <a
        href="{{ $serviceUrl }}"
        wire:navigate
        class="block"
        aria-label="{{ __('Read :title by :author', ['title' => $service->title, 'author' => $service->persona->name]) }}"
    >
        <p
            class="line-clamp-2 text-sm text-zinc-600 dark:text-zinc-300"
            data-test="service-card-excerpt"
        >{{ $service->excerpt() }}</p>
    </a>

    @if ($editUrl ?? null)
        <footer class="flex items-center justify-end">
            <a
                href="{{ $editUrl }}"
                wire:navigate
                class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 bg-white px-2.5 py-1 text-xs font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200 dark:hover:bg-zinc-700"
                data-test="service-card-edit"
            >
                <flux:icon.pencil-square class="h-3.5 w-3.5" />
                <span>{{ __('Edit') }}</span>
            </a>
        </footer>
    @endif
</article>
