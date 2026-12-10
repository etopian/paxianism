{{-- The read view of a Service --
     included by the PROFILE page's
     Services tab branch
     (`resources/views/livewire/profiles/show.blade.php`):
     the profile renders the header and the
     tab bar, this renders the service
     inside the tab. The body was sanitized
     at SAVE time (`App\Support\HtmlSanitizer`,
     wired into `Service::boot()`), so it may
     be echoed with `{!! !!}` -- the only
     sanctioned rich-text path. `$this` is
     `Profiles\Show` (`canEditService` lives
     there). --}}

{{-- The read view fills the WHOLE width of the
     page (the profile's own container), so the
     description, the images and the tables use
     every pixel the layout gives them.

     The content sits in a PANEL: a zinc
     surface with a hairline border and a
     shadow, the same card treatment the rest
     of the app uses (the community post, the
     About page's sections). The palette is
     the site's own -- zinc neutrals in both
     appearances -- so the panel separates the
     service from the page without shouting.
     --}}
<div
    class="w-full space-y-6 rounded-xl border border-zinc-200 bg-zinc-50 p-5 shadow-sm sm:p-8 dark:border-zinc-700 dark:bg-zinc-800/40"
    data-test="service-show"
>
    <header class="space-y-3" data-test="service-show-header">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0 space-y-2">
                <h1
                    class="text-2xl font-semibold text-zinc-900 sm:text-3xl dark:text-zinc-50"
                    data-test="service-show-title"
                >
                    {{ $service->title }}
                </h1>
                <p class="text-sm text-zinc-500 dark:text-zinc-400" data-test="service-show-byline">
                    {{ __('Offered by') }}
                    <a
                        href="{{ route('persona.show', ['persona' => $service->persona->slug]) }}"
                        wire:navigate
                        class="font-medium text-zinc-700 hover:underline dark:text-zinc-200"
                        data-test="service-show-persona"
                    >{{ $service->persona->name }}</a>
                    <span aria-hidden="true" class="mx-1">·</span>
                    <span data-test="service-show-date">{{ $service->created_at?->isoFormat('LL') }}</span>
                    @if ($service->location)
                        <span aria-hidden="true" class="mx-1">·</span>
                        <span
                            class="inline-flex items-center gap-1"
                            data-test="service-show-location"
                        >
                            <flux:icon.map-pin class="h-3.5 w-3.5" />
                            {{ $service->location }}
                        </span>
                    @endif
                </p>
            </div>

            @if ($this->canEditService)
                <a
                    href="{{ route('services.edit', ['service' => $service->slug]) }}"
                    wire:navigate
                    class="inline-flex shrink-0 items-center gap-1.5 rounded-full border border-zinc-200 bg-white px-4 py-1.5 text-sm font-medium text-zinc-700 shadow-sm hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:bg-zinc-700"
                    data-test="service-show-edit"
                >
                    <flux:icon.pencil-square class="h-4 w-4" />
                    <span>{{ __('Edit') }}</span>
                </a>
            @endif
        </div>

        @if (! $service->is_public)
            <p
                class="inline-flex items-center rounded-full border border-amber-300 bg-amber-50 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-amber-800 dark:border-amber-700 dark:bg-amber-950/60 dark:text-amber-200"
                data-test="service-show-draft"
            >
                {{ __('Draft — only the managers of :name can see this service.', ['name' => $service->persona->name]) }}
            </p>
        @endif

        @if ($service->summary !== null && $service->summary !== '')
            <p class="text-base text-zinc-600 dark:text-zinc-300" data-test="service-show-summary">
                {{ $service->summary }}
            </p>
        @endif
    </header>

    <div
        class="prose prose-zinc max-w-none dark:prose-invert"
        data-test="service-show-body"
    >
        {!! $service->body_html !!}
    </div>
</div>
