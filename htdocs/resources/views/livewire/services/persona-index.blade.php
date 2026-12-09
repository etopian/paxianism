{{-- The services ONE persona offers --
     rendered as the profile's
     "Services" tab
     (`/p/{persona:slug}/services`).

     A manager gets the "Add service"
     button above the list and sees the
     drafts (with a "Draft" badge); a
     visitor sees the public services
     only.

     Empty states: the OWNER's own tab
     shows ONLY the create button (the
     empty state repeats the button that
     is already on the page); a VISITOR
     gets the quiet line -- they have no
     button, so a blank tab would look
     broken. --}}

<div class="mx-auto w-full max-w-[1240px] space-y-6" data-test="services-persona-index">
    @if ($showHeader)
        <header class="flex items-start justify-between gap-4">
            <h1 class="text-2xl font-semibold sm:text-3xl" data-test="services-persona-index-title">
                {{ __('Services by :name', ['name' => $persona->name]) }}
            </h1>
        </header>
    @endif

    @if ($this->canPublish)
        {{-- Right-aligned where it sits when
             the list has rows. --}}
        <div class="flex justify-end">
            <a
                href="{{ route('services.create') }}"
                wire:navigate
                class="inline-flex items-center gap-1.5 rounded-full bg-rose-500 px-4 py-1.5 text-sm font-medium text-white shadow hover:bg-rose-600"
                data-test="services-add-button"
            >
                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M12 5v14M5 12h14" />
                </svg>
                <span>{{ __('Add service') }}</span>
            </a>
        </div>
    @endif

    @if ($this->services->isEmpty())
        @unless ($this->canPublish)
            <div class="rounded-lg border border-dashed border-zinc-200 p-8 text-center dark:border-zinc-700" data-test="services-persona-empty">
                <p class="text-sm text-zinc-500 dark:text-zinc-400">
                    {{ __('No public services yet.') }}
                </p>
            </div>
        @endunless
    @else
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3" data-test="services-persona-grid">
            @foreach ($this->services as $service)
                <x-service-card
                    :service="$service"
                    :edit-url="$this->canPublish ? route('services.edit', ['service' => $service->slug]) : null"
                />
            @endforeach
        </div>

        <div class="mt-6">
            {{ $this->services->links() }}
        </div>
    @endif
</div>
