<?php

declare(strict_types=1);

namespace App\Livewire\Auth;

use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * The "sign in to continue" modal.
 *
 * A visitor who has NOT signed in yet clicks a control that needs
 * an account -- the heart on a track card, the repost button, the
 * follow button -- and gets THIS modal instead of a button that
 * silently does nothing. It offers the two ways in: create an
 * account or log in.
 *
 * The buttons themselves are plain markup (they carry a
 * `data-auth-required` attribute), and ONE delegated listener in
 * `resources/js/app.js` turns a click on such a button into the
 * `auth-required` window event. The listener below turns that
 * event into an open modal.
 *
 * The window event (and not a Livewire `#[On]` handler) is used on
 * purpose: Livewire v4 only catches events that carry Livewire's
 * own marker, so a plain
 * `window.dispatchEvent(new CustomEvent('auth-required'))` would
 * never reach an `#[On]` handler. The same pattern the lyrics
 * modal and the share modal use.
 */
class AuthModal extends Component
{
    /**
     * Whether the modal is open. Bound with `wire:model` on the
     * `<flux:modal>`.
     */
    public bool $open = false;

    /**
     * Why the modal was opened ("like", "repost", "follow", ...).
     * It picks the headline of the modal.
     */
    public string $reason = '';

    /**
     * Open the modal, optionally with a reason.
     */
    public function show(string $reason = ''): void
    {
        $this->reason = $reason;
        $this->open = true;
    }

    /**
     * Close the modal.
     */
    public function close(): void
    {
        $this->open = false;
        $this->reason = '';
    }

    public function render(): View
    {
        return view('livewire.auth.auth-modal', [
            'reasonLabel' => $this->reasonLabel(),
        ]);
    }

    /**
     * The headline for the current reason.
     */
    private function reasonLabel(): string
    {
        return match ($this->reason) {
            'like' => __('Sign in to like this track.'),
            'repost' => __('Sign in to repost this track.'),
            'follow' => __('Sign in to follow this artist.'),
            default => __('Sign in to continue.'),
        };
    }
}
