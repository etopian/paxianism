<!DOCTYPE html>
{{-- No `class="dark"` here. The inline
     @fluxAppearance script in
     `resources/views/partials/head.blade.php`
     sets the class from
     `localStorage['flux.appearance']` (or the
     system preference for first-time visitors)
     BEFORE the body paints, so there is no
     flash. Hardcoding `class="dark"` would
     force dark mode for users who picked
     light (or who land on the auth pages
     without a saved preference and want the
     OS-driven mode). --}}
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="{{ \App\Support\Appearance::htmlClass() }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white antialiased dark:bg-linear-to-b dark:from-neutral-950 dark:to-neutral-900">
        <div class="bg-background flex min-h-svh flex-col items-center justify-center gap-6 p-6 md:p-10">
            <div class="flex w-full max-w-sm flex-col gap-2">
                <a href="{{ route('home') }}" class="flex flex-col items-center gap-2 font-medium" wire:navigate>
                    <span class="flex h-9 w-9 mb-1 items-center justify-center rounded-md">
                        <x-app-logo-icon class="size-9 object-contain" />
                    </span>
                    <span class="sr-only">{{ config('app.name', 'Paxianism') }}</span>
                </a>
                <div class="flex flex-col gap-6">
                    {{ $slot }}
                </div>
            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
