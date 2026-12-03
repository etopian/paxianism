<?php

use App\Concerns\ProfileValidationRules;
use App\Livewire\Actions\UpdateProfile;
use App\Rules\SupportedImageMime;
use Flux\Flux;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Profile settings')] class extends Component {
    use ProfileValidationRules, WithFileUploads;

    public string $name = '';

    public string $email = '';

    public ?string $bio = null;

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $avatar = null;

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $user = Auth::user();
        $this->name = $user->name;
        $this->email = $user->email;
        $this->bio = $user->bio;
    }

    /**
     * Validation rules for the profile form. Bio is optional with a
     * 1000-char cap; avatar is optional but, when supplied, must be a
     * server-detected jpeg/png ≤ 2 MB.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        $userId = Auth::id();

        return [
            'name' => $this->nameRules(),
            'email' => $this->emailRules($userId),
            'bio' => ['nullable', 'string', 'max:1000'],
            'avatar' => ['nullable', new SupportedImageMime, 'max:2048'],
        ];
    }

    /**
     * Update the profile information for the currently authenticated user.
     */
    public function updateProfileInformation(): void
    {
        $validated = $this->validate();

        (new UpdateProfile)->update(Auth::user(), $validated);

        // Clear the temporary upload so the form re-renders without
        // it. `$this->avatar = null` would re-trigger validation on
        // the (now-empty) field, so we use `reset()` to drop the
        // property without validation side-effects.
        $this->reset('avatar');

        Flux::toast(variant: 'success', text: __('Profile updated.'));
    }

    /**
     * Remove the user's avatar and delete the file from disk.
     */
    public function deleteAvatar(): void
    {
        $user = Auth::user();

        if ($user->avatar_path !== null && Storage::disk('public')->exists($user->avatar_path)) {
            Storage::disk('public')->delete($user->avatar_path);
        }

        $user->forceFill(['avatar_path' => null])->save();

        Flux::toast(variant: 'success', text: __('Avatar removed.'));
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

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Profile settings') }}</flux:heading>

    <x-pages::settings.layout :heading="__('Profile')" :subheading="__('Update your name, bio, and avatar')">
        <form wire:submit="updateProfileInformation" class="my-6 w-full space-y-6">
            <div class="flex items-start gap-4">
                <div class="shrink-0">
                    @if ($avatar)
                        <img
                            src="{{ $avatar->temporaryUrl() }}"
                            alt="{{ __('Avatar preview') }}"
                            class="h-20 w-20 rounded-full object-cover ring-2 ring-rose-500"
                        />
                    @elseif (Auth::user()->avatar_path)
                        <img
                            src="{{ \App\Support\StorageUrl::public(Auth::user()->avatar_path, Auth::user()->avatarVersion()) }}"
                            alt="{{ Auth::user()->name }}"
                            class="h-20 w-20 rounded-full object-cover"
                        />
                    @else
                        <div class="flex h-20 w-20 items-center justify-center rounded-full bg-rose-500 text-2xl font-medium text-white">
                            {{ Auth::user()->initials() }}
                        </div>
                    @endif
                </div>

                <div class="flex-1 space-y-2">
                    <flux:input
                        wire:model="avatar"
                        :label="__('Avatar')"
                        type="file"
                        accept="image/jpeg,image/png"
                    />
                    <p class="text-xs text-zinc-500 dark:text-zinc-400">
                        {{ __('JPEG or PNG, up to 2 MB.') }}
                    </p>
                    @if (Auth::user()->avatar_path)
                        <button
                            type="button"
                            wire:click="deleteAvatar"
                            wire:confirm="{{ __('Remove your avatar?') }}"
                            class="inline-flex items-center gap-1 text-xs text-rose-600 hover:underline"
                            data-test="remove-avatar-button"
                        >
                            <flux:icon.trash class="h-3.5 w-3.5" />
                            {{ __('Remove avatar') }}
                        </button>
                    @endif
                </div>
            </div>

            <flux:input wire:model="name" :label="__('Display name')" type="text" required autofocus autocomplete="name" />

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

            <flux:textarea
                wire:model="bio"
                :label="__('Bio')"
                :placeholder="__('Tell listeners a little about yourself…')"
                rows="3"
                maxlength="1000"
            />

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
</section>