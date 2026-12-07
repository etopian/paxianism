{{-- Modal: "sign in to continue".

     Mounted at the bottom of `layouts/landing.blade.php` as a
     top-level `<livewire:auth.auth-modal />`, so EVERY page a
     guest can reach can open it.

     The opener is ONE delegated listener in `resources/js/app.js`:
     a click on a control that carries `data-auth-required` (the
     heart on a track card, the repost button, the follow button)
     is turned into the `auth-required` window event. The Alpine
     listener below opens the modal.

     It is an Alpine listener and NOT a Livewire `#[On]` listener on
     purpose: Livewire v4 only catches events that carry Livewire's
     own marker, so a plain
     `window.dispatchEvent(new CustomEvent('auth-required'))`
     would never reach an `#[On]` handler. The same pattern the
     lyrics modal and the share modal use.

     The `x-on` sits on the `<flux:modal>` element itself (the
     wrapper), because the modal's CONTENT is only rendered once it
     is open. --}}

<flux:modal
    wire:model="open"
    focusable
    class="max-w-md"
    x-data="authModal"
    x-on:auth-required.window="showFromEvent($event)"
    data-test="auth-modal"
>
    <div class="space-y-5">
        <div class="text-center">
            <div class="mx-auto mb-3 flex size-12 items-center justify-center rounded-full bg-rose-50 dark:bg-rose-950/40">
                <flux:icon.lock-closed class="size-6 text-rose-600 dark:text-rose-400" />
            </div>

            <flux:heading size="lg">{{ __('Join Paxianism') }}</flux:heading>

            <flux:subheading>
                {{ $reasonLabel }}
            </flux:subheading>
        </div>

        <div class="space-y-2">
            <flux:button
                href="{{ route('register') }}"
                variant="primary"
                class="w-full"
                icon="user-plus"
                data-test="auth-modal-register"
            >
                {{ __('Create an account') }}
            </flux:button>

            <flux:button
                href="{{ route('login') }}"
                variant="outline"
                class="w-full"
                icon="arrow-right-start-on-rectangle"
                data-test="auth-modal-login"
            >
                {{ __('Log in') }}
            </flux:button>

            <flux:button
                variant="ghost"
                class="w-full"
                icon="x-mark"
                x-on:click="$wire.close()"
                data-test="auth-modal-cancel"
            >
                {{ __('Not now') }}
            </flux:button>
        </div>

        <p class="text-center text-xs text-zinc-500 dark:text-zinc-400">
            {{ __('Paxianism is free, and it is yours to keep.') }}
        </p>
    </div>
</flux:modal>
