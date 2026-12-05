{{-- The "acting as" banner.

     When the signed-in account is acting as a persona that is NOT
     its default one, a banner names the identity every public
     action will be attributed to, with two ways out: back to the
     account's own default persona, and into the persona management
     page.

     The banner wears the site's palette: zinc neutrals with the
     ROSE accent (the same accent the badges, the notices and the
     primary actions use), in light AND in dark mode -- a rose
     tint over the light surface, a deep rose over the dark one.

     It mirrors the impersonation banner: without it an account
     could like, comment and upload as its band without noticing.
     A guest (or an account on its default persona) sees nothing
     at all -- the banner never advertises the persona machinery
     to the public. --}}
@php
    $bannerPersona = auth()->check() ? auth()->user()->activePersona() : null;
    $isDefault = $bannerPersona !== null
        && (int) auth()->user()->default_persona_id === (int) $bannerPersona->id;
@endphp

@if (auth()->check() && $bannerPersona !== null && ! $isDefault)
    <div
        class="bg-rose-50 px-4 py-2 text-sm text-rose-900 dark:bg-rose-950/60 dark:text-rose-100"
        data-test="persona-banner"
    >
        <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-2">
            <p class="inline-flex items-center gap-2">
                <flux:icon.megaphone class="h-4 w-4" />
                <span>
                    {{ __('Acting as') }}
                    <a
                        href="{{ route('persona.show', ['persona' => $bannerPersona]) }}"
                        wire:navigate
                        class="font-semibold underline decoration-rose-400 underline-offset-2 hover:decoration-rose-600 dark:decoration-rose-500 dark:hover:decoration-rose-400"
                        data-test="persona-banner-name"
                    >{{ $bannerPersona->name }}</a>
                    @if ($bannerPersona->isBlocked())
                        {{-- Moderation state: the persona is hidden
                             from the public site until the block is
                             lifted. --}}
                        <span
                            class="ms-2 inline-flex items-center gap-1 rounded-full bg-rose-700 px-2 py-0.5 text-xs font-semibold text-white dark:bg-rose-600"
                            data-test="persona-banner-blocked"
                        >
                            <flux:icon.no-symbol class="h-3 w-3" />
                            {{ __('Blocked') }}
                        </span>
                    @endif
                </span>
            </p>

            <div class="inline-flex items-center gap-3">
                <a
                    href="{{ route('personas.index') }}"
                    wire:navigate
                    class="font-medium underline decoration-rose-400 underline-offset-2 hover:decoration-rose-600 dark:decoration-rose-500 dark:hover:decoration-rose-400"
                    data-test="persona-banner-manage"
                >{{ __('Manage personas') }}</a>

                <form method="POST" action="{{ route('personas.deactivate') }}">
                    @csrf
                    <button
                        type="submit"
                        class="inline-flex items-center gap-1.5 rounded-md border border-rose-300 bg-white/70 px-2.5 py-1 text-xs font-medium text-rose-900 transition hover:bg-white dark:border-rose-800 dark:bg-rose-900/40 dark:text-rose-100 dark:hover:bg-rose-900/70"
                        data-test="persona-banner-leave"
                    >
                        <flux:icon.x-mark class="h-3.5 w-3.5" />
                        {{ __('Act as :name', ['name' => auth()->user()->defaultPersona()?->name ?? __('yourself')]) }}
                    </button>
                </form>
            </div>
        </div>
    </div>
@endif
