<x-layouts::auth :title="__('Register')">
    <div class="flex flex-col gap-6">
        <x-auth-header :title="__('Create an account')" :description="__('Enter your details below to create your account')" />

        <!-- Session Status -->
        <x-auth-session-status class="text-center" :status="session('status')" />

        @if ($teamInvitation)
            <x-team-invitation-alert :invitation="$teamInvitation" :action="__('Register')" />
        @endif

        <form method="POST" action="{{ route('register.store') }}" class="flex flex-col gap-6">
            @csrf
            <!-- Name -->
            <flux:input
                name="name"
                :label="__('Name')"
                :value="old('name')"
                type="text"
                required
                autofocus
                autocomplete="name"
                :placeholder="__('Full name')"
            />

            <!-- Email Address -->
            <flux:input
                name="email"
                :label="__('Email address')"
                :value="old('email')"
                type="email"
                required
                autocomplete="email"
                placeholder="email@example.com"
            />

            <!-- Password -->
            <flux:input
                name="password"
                :label="__('Password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Password')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <!-- Confirm Password -->
            <flux:input
                name="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Confirm password')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <!-- The agreement. The checkbox is REQUIRED: the rule
                 lives in `App\Actions\Fortify\CreateNewUser`
                 ('terms' => ['accepted', 'required']), and the
                 moment it was accepted is stored on the account
                 (users.terms_accepted_at).

                 A plain <input type="checkbox"> on purpose: the
                 registration form is a plain POST (no Livewire), so
                 the browser has to post the value itself. -->
            <div class="space-y-2" data-test="register-terms">
                <div class="flex items-start gap-2">
                    <input
                        type="checkbox"
                        name="terms"
                        id="terms"
                        value="1"
                        required
                        @checked(old('terms'))
                        class="mt-0.5 size-4 shrink-0 rounded border-zinc-300 accent-rose-500 focus:ring-2 focus:ring-rose-500 focus:ring-offset-0 dark:border-white/10 dark:bg-white/10"
                        data-test="register-terms-checkbox"
                    >

                    <label for="terms" class="text-sm leading-relaxed text-zinc-700 dark:text-zinc-300">
                        {{ __('I agree to the') }}
                        <flux:link
                            :href="route('terms.show')"
                            wire:navigate
                            class="font-medium"
                            data-test="register-terms-link"
                        >
                            {{ __('Terms of Service') }}
                        </flux:link>
                        {{ __('and the') }}
                        <flux:link
                            :href="route('policy.show')"
                            wire:navigate
                            class="font-medium"
                            data-test="register-policy-link"
                        >
                            {{ __('Privacy Policy') }}
                        </flux:link>.
                    </label>
                </div>

                <flux:error name="terms" />

                {{-- The human check (docs/TURNSTILE.md): the widget
                     injects the token as the hidden
                     `cf-turnstile-response` input, and the rule on
                     that attribute reports here (Flux renders the
                     errors of its own inputs automatically; a plain
                     input needs this). --}}
                <flux:error name="cf-turnstile-response" />
            </div>

            <x-turnstile-widget />

            <div class="flex items-center justify-end">
                <flux:button icon="user-plus" type="submit" variant="primary" class="w-full" data-test="register-user-button">
                    {{ __('Create account') }}
                </flux:button>
            </div>
        </form>

        <div class="space-x-1 rtl:space-x-reverse text-center text-sm text-zinc-600 dark:text-zinc-400">
            <span>{{ __('Already have an account?') }}</span>
            <flux:link
                :href="$teamInvitation ? route('login', ['invitation' => $teamInvitation['code']]) : route('login')"
                data-test="team-invitation-login-link"
                wire:navigate
            >
                {{ __('Log in') }}
            </flux:link>
        </div>
    </div>
</x-layouts::auth>
