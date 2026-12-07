<?php

use App\Livewire\Actions\UpdateProfile;
use App\Concerns\ProfileValidationRules;
use App\Support\ProfileSections;
use Flux\Flux;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Profile settings')] class extends Component {
    use ProfileValidationRules;

    public string $name = '';

    public string $email = '';

    /**
     * The profile sections the account's DEFAULT persona switched
     * off.
     *
     * A public property, so it is untrusted input: `saveSections()`
     * only accepts the slugs the app knows about.
     *
     * @var array<int, string>
     */
    public array $hiddenSections = [];

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $user = Auth::user();
        $this->name = $user->name;
        $this->email = $user->email;
        $this->hiddenSections = $this->defaultPersona()?->hiddenSectionSlugs() ?? [];
    }

    /**
     * The account's default persona -- the public identity its
     * profile settings page is about.
     */
    #[Computed]
    public function defaultPersona(): ?\App\Models\Persona
    {
        return Auth::user()?->defaultPersona();
    }

    /**
     * Whether the account may edit a persona's public profile.
     *
     * The same permission the persona's own manage page asks for:
     * without it the account keeps its personas but cannot change
     * how they look.
     */
    #[Computed]
    public function canManageSections(): bool
    {
        $user = Auth::user();
        $persona = $this->defaultPersona();

        if ($user === null || $persona === null) {
            return false;
        }

        // The rule lives in the policy (`PersonaPolicy::update`):
        // the persona's role AND the `manage-personas` permission.
        return Gate::forUser($user)->allows('update', $persona);
    }

    /**
     * Save the sections the default persona switched off.
     */
    public function saveSections(): void
    {
        if (! $this->canManageSections) {
            return;
        }

        $persona = $this->defaultPersona();

        if ($persona === null) {
            return;
        }

        $validated = $this->validate([
            'hiddenSections' => ['array'],
            'hiddenSections.*' => ['string', 'in:'.implode(',', ProfileSections::slugs())],
        ], [
            'hiddenSections.*.in' => __('Unknown profile section.'),
        ]);

        $persona->forceFill([
            'hidden_sections' => array_values(array_unique($validated['hiddenSections'])),
        ])->save();

        Flux::toast(variant: 'success', text: __('The profile sections have been saved.'));
    }

    /**
     * Validation rules. Only the ACCOUNT fields live here: the
     * public identity (display name, bio, avatar, banner) is a
     * PERSONA and is edited on the persona's manage page.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        $userId = Auth::id();

        return [
            'name' => $this->nameRules(),
            'email' => $this->emailRules($userId),
        ];
    }

    /**
     * Update the account information for the currently authenticated user.
     */
    public function updateProfileInformation(): void
    {
        $validated = $this->validate();

        (new UpdateProfile)->update(Auth::user(), $validated);

        Flux::toast(variant: 'success', text: __('Account updated.'));
    }

    /**
     * Send an email verification notification to the current user.
     */
    public function resendVerificationNotification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false));

            return;
        }

        $user->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
    }

    #[Computed]
    public function hasUnverifiedEmail(): bool
    {
        return Auth::user() instanceof MustVerifyEmail && ! Auth::user()->hasVerifiedEmail();
    }

    #[Computed]
    public function showDeleteUser(): bool
    {
        return ! Auth::user() instanceof MustVerifyEmail
            || (Auth::user() instanceof MustVerifyEmail && Auth::user()->hasVerifiedEmail());
    }
}; ?>

<section class="w-full" x-data="{ tab: 'account' }">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Profile settings') }}</flux:heading>

    {{-- The tabs. "Account" is the account itself; "Profile
         sections" is the public face -- the tabs of the profile
         the visitors see. The second one needs the
         `manage-personas` permission, so it is only offered to
         the accounts that may edit a persona. --}}
    <div
        role="tablist"
        class="mt-6 flex gap-1 border-b border-zinc-200 dark:border-zinc-700"
        data-test="settings-profile-tabs"
    >
        <button
            type="button"
            role="tab"
            x-on:click="tab = 'account'"
            x-bind:aria-selected="tab === 'account'"
            class="border-b-2 px-3 py-2.5 text-sm font-medium transition"
            x-bind:class="tab === 'account'
                ? 'border-rose-500 text-rose-600 dark:text-rose-400'
                : 'border-transparent text-zinc-600 hover:border-zinc-300 hover:text-zinc-900 dark:text-zinc-400 dark:hover:border-zinc-600 dark:hover:text-zinc-100'"
            data-test="settings-profile-tab-account"
        >
            <flux:icon.user-circle class="h-4 w-4" />
            {{ __('Account') }}
        </button>

        @if ($this->canManageSections)
            <button
                type="button"
                role="tab"
                x-on:click="tab = 'sections'"
                x-bind:aria-selected="tab === 'sections'"
                class="border-b-2 px-3 py-2.5 text-sm font-medium transition"
                x-bind:class="tab === 'sections'
                    ? 'border-rose-500 text-rose-600 dark:text-rose-400'
                    : 'border-transparent text-zinc-600 hover:border-zinc-300 hover:text-zinc-900 dark:text-zinc-400 dark:hover:border-zinc-600 dark:hover:text-zinc-100'"
                data-test="settings-profile-tab-sections"
            >
                <flux:icon.rectangle-group class="h-4 w-4" />
                {{ __('Profile sections') }}
            </button>
        @endif
    </div>

    <div x-show="tab === 'account'" x-cloak>
    <x-pages::settings.layout :heading="__('Account')" :subheading="__('Update your account name and email')">
        <form wire:submit="updateProfileInformation" class="my-6 w-full space-y-6">
            <flux:input wire:model="name" :label="__('Account name')" type="text" required autofocus autocomplete="name" />

            <div>
                <flux:input wire:model="email" :label="__('Email')" type="email" required autocomplete="email" />

                @if ($this->hasUnverifiedEmail)
                    <div>
                        <flux:text class="mt-4">
                            {{ __('Your email address is unverified.') }}

                            <flux:link class="text-sm cursor-pointer" wire:click.prevent="resendVerificationNotification">
                                {{ __('Click here to re-send the verification email.') }}
                            </flux:link>
                        </flux:text>

                        @if (session('status') === 'verification-link-sent')
                            <flux:text class="mt-2 font-medium !dark:text-green-400 !text-green-600">
                                {{ __('A new verification link has been sent to your email address.') }}
                            </flux:text>
                        @endif
                    </div>
                @endif
            </div>

            <p class="text-sm text-zinc-500 dark:text-zinc-400">
                {{ __('Your public identity — the name listeners see, your bio and your avatar — belongs to your personas. Manage them under "My personas".') }}
            </p>

            <div class="flex items-center gap-4">
                <div class="flex items-center justify-end">
                    <flux:button icon="check" variant="primary" type="submit" class="w-full" data-test="update-profile-button">
                        {{ __('Save') }}
                    </flux:button>
                </div>
            </div>
        </form>

        @if ($this->showDeleteUser)
            <livewire:pages::settings.delete-user-form />
        @endif
    </x-pages::settings.layout>
    </div>

    @if ($this->canManageSections)
        <div x-show="tab === 'sections'" x-cloak>
            <x-pages::settings.layout
                :heading="__('Profile sections')"
                :subheading="__('Choose the sections your public profile shows')"
            >
                <form wire:submit="saveSections" class="my-6 w-full space-y-6">
                    @if ($this->defaultPersona)
                        <p class="text-sm text-zinc-500 dark:text-zinc-400">
                            {{ __('These settings apply to your public profile:') }}
                            <span class="font-medium text-zinc-700 dark:text-zinc-200">{{ $this->defaultPersona->name }}</span>
                        </p>
                    @endif

                    <x-profile-sections-editor
                        property="hiddenSections"
                        :hidden="$hiddenSections"
                        test-prefix="settings-profile-sections"
                    />

                    <flux:error name="hiddenSections" />

                    <div class="flex items-center justify-end">
                        <flux:button icon="check" variant="primary" type="submit" data-test="settings-profile-sections-save">
                            {{ __('Save') }}
                        </flux:button>
                    </div>
                </form>
            </x-pages::settings.layout>
        </div>
    @endif
</section>
