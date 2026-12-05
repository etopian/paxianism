// A guest who clicks a control that needs an account gets the
// "sign in to continue" modal instead of a silent no-op.
//
// ONE delegated listener handles every such control: the buttons
// carry a `data-auth-required` attribute ("like", "repost",
// "follow", ...) and nothing else. The markup stays declarative
// and the behaviour lives in one place.
//
// The listener runs in the CAPTURE phase on purpose: the event has
// not reached the button yet, so `stopPropagation()` keeps the
// button's own handler from running at all -- the guest's click
// must not reach the server (a Livewire `wire:click` or an Alpine
// `@click` on the same button).
//
// The modal itself lives in `resources/views/livewire/auth/
// auth-modal.blade.php`; it listens for the `auth-required` window
// event and opens itself.
export function registerAuthRequiredListener() {
    document.addEventListener('click', (event) => {
        const target = event.target;

        const trigger = target instanceof Element
            ? target.closest('[data-auth-required]')
            : null;

        if (! trigger) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        window.dispatchEvent(new CustomEvent('auth-required', {
            detail: { reason: trigger.getAttribute('data-auth-required') || '' },
        }));
    }, true);
}
