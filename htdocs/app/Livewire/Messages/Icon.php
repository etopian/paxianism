<?php

declare(strict_types=1);

namespace App\Livewire\Messages;

use App\Messaging\Conversation;
use App\Models\MessengerThread;
use App\Models\User;
use App\Support\Reverb;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The message icon in the header.
 *
 * It renders the number of unread messages and -- because it
 * listens to the account's own broadcast channel -- it is also
 * what tells the user that a NEW message arrived while they were
 * busy on another page: the icon pulses and a small notification
 * pops up under it.
 *
 * The signal is a BROADCAST: the server announces every new
 * notification on the account's private channel (`users.{id}`) and
 * this component re-reads the unread count when it hears one. A
 * higher count means somebody wrote to the user. Without a
 * broadcaster the component falls back to a poll (every ten
 * seconds, paused while the browser tab is in the background).
 */
class Icon extends Component
{
    /**
     * The number of messages the user has not read yet.
     *
     * Locked: the client must not be able to inflate the badge.
     * The value is recomputed on every poll, and the comparison
     * with the previous value is what drives the notification --
     * so it has to survive from one request to the next, which is
     * why it is a public property (a private one would be lost
     * when Livewire re-hydrates the component).
     */
    #[Locked]
    public int $unread = 0;

    /**
     * The message that triggered the last notification.
     *
     * `null` means there is nothing to show. The array holds
     * everything the pop-up renders, so the pop-up itself is plain
     * server-rendered markup -- no client-side templating.
     *
     * @var array{actor_id: int, actor_name: string, actor_username: string, body: string, thread_id: int}|null
     */
    public ?array $arrival = null;

    public function mount(): void
    {
        // The rule lives in the policy (`MessengerThreadPolicy::viewAny`).
        abort_unless(Gate::forUser(Auth::user())->allows('viewAny', MessengerThread::class), 403);

        /** @var User $user */
        $user = Auth::user();

        $this->unread = app(Conversation::class)->unreadCount($user);
    }

    /**
     * Re-read the unread count.
     *
     * The caller is either the broadcaster (the account's own
     * channel announced a new notification) or the fallback poll
     * (a deployment without a broadcaster).
     *
     * A higher count means a message arrived; a lower one means
     * the user read the messages somewhere else (the thread page,
     * another tab) -- in that case the notification is dropped,
     * because it is stale.
     */
    public function refreshUnread(): void
    {
        /** @var User $user */
        $user = Auth::user();

        $count = app(Conversation::class)->unreadCount($user);

        if ($count > $this->unread) {
            $this->unread = $count;
            $this->arrival = $this->arrivalDetails($user);

            // Tell the client that something just arrived. The
            // event is dispatched on the component root and
            // bubbles, so the Alpine scope in the view opens the
            // pop-up. The DOM is updated before the event is
            // fired, so the pop-up is already there when it
            // opens.
            $this->dispatch(
                'message-received',
                threadId: $this->arrival['thread_id'] ?? null,
            );

            return;
        }

        if ($count < $this->unread) {
            $this->unread = $count;
            $this->arrival = null;
        }
    }

    /**
     * Close the notification pop-up.
     */
    public function dismiss(): void
    {
        $this->arrival = null;
    }

    /**
     * The details of the message that triggered the notification.
     *
     * @return array{actor_id: int, actor_name: string, actor_username: string, body: string, thread_id: int}|null
     */
    private function arrivalDetails(User $user): ?array
    {
        return app(Conversation::class)->latestArrival($user);
    }

    public function render(): View
    {
        return view('livewire.messages.icon', [
            'unread' => $this->unread,
            'arrival' => $this->arrival,
            // With a broadcaster the badge follows the channel; the
            // poll is only the fallback for a deployment without
            // one.
            'liveUpdates' => Reverb::configured(),
        ]);
    }
}
