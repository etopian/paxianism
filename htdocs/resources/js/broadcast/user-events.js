// The account's own broadcast channel.
//
// The server announces every new notification on the account's
// PRIVATE channel (`users.{id}` -- see `App\Events\UserNotificationReceived`)
// and this listener turns that into a WINDOW event the header's
// components listen to:
//
//   user-notification  ->  the bell re-reads its unread count,
//                          the messages icon re-reads its own
//
// The payload is only a MARKER: the components ask the server for
// the fresh numbers, so the badge can never disagree with the
// database.
//
// The subscription is made HERE, by hand, and NOT with Livewire's
// `#[On('echo-private:...')]` attribute: Livewire parses every echo
// listener it finds on a component at init time and warns "Laravel
// Echo cannot be found" on the console when `window.Echo` does not
// exist -- which would light up the console on every page of a
// deployment without a broadcaster and fail the browser smoke tests.
// This module only subscribes when BOTH are true: the server
// injected a BroadcastConfig (signed-in + `BROADCAST_CONNECTION=reverb`)
// AND the page carries the `data-broadcast-user` marker. A guest
// never opens a socket at all.
//
// The marker lives on the shared app header, so there is exactly
// ONE subscription per page -- the bell and the messages icon share
// it.

let subscribedChannel = null;

function leaveSubscribedChannel() {
    if (window.Echo && subscribedChannel) {
        window.Echo.leave(subscribedChannel);
        subscribedChannel = null;
    }
}

function subscribeToUserChannel() {
    // A wire:navigate swap means a new page: drop the previous
    // subscription first (leave() is a no-op when nothing is
    // subscribed).
    leaveSubscribedChannel();

    if (! window.Echo) {
        return;
    }

    const marker = document.querySelector('[data-broadcast-user]');
    if (! marker) {
        return;
    }

    const userId = marker.dataset.broadcastUser;
    if (! userId) {
        return;
    }

    subscribedChannel = `users.${userId}`;

    window.Echo
        .private(subscribedChannel)
        .listen('UserNotificationReceived', (event) => {
            window.dispatchEvent(new CustomEvent('user-notification', {
                detail: event ?? {},
            }));
        });
}

export function initUserEventsListener() {
    subscribeToUserChannel();

    // Every wire:navigate page change re-reads the marker.
    window.addEventListener('livewire:navigated', subscribeToUserChannel);
}
