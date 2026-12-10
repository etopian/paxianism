<?php

declare(strict_types=1);

namespace App\Livewire\Notifications;

use App\Support\Reverb;
use App\Support\TrackUrl;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * The notification bell in the header bar.
 *
 * It shows the number of unread notifications (the bell "lights
 * up" while there are any) and opens a small dropdown with the
 * most recent notifications plus a link to the notifications
 * page.
 *
 * The dropdown is opened client-side (Alpine), so it opens
 * instantly -- the content is already rendered. The badge is kept
 * up to date by a BROADCAST: the server announces every new
 * notification on the account's own channel (`users.{id}`), and
 * this component re-reads the count when it hears one.
 *
 * Without a broadcaster (no Reverb) the component falls back to a
 * poll, so the badge still moves -- just later, and at the price
 * of a request every fifteen seconds.
 *
 * The open/closed state lives in Alpine, NOT in a Livewire
 * property: a Livewire round trip per click would make the
 * dropdown feel laggy.
 *
 * @property-read Collection<int, DatabaseNotification> $recent
 */
class Bell extends Component
{
    /**
     * The number of unread notifications.
     *
     * Locked: the client must not be able to inflate the badge.
     * It is recomputed on every poll.
     */
    public int $unread = 0;

    /**
     * How many notifications the dropdown shows.
     */
    private const PREVIEW_COUNT = 5;

    /**
     * The per-request cache of track lookups used by
     * `trackUrl()`. Private on purpose: Livewire only hydrates
     * the public properties, so this is empty again on the next
     * request -- which is exactly the cache lifetime we want.
     */
    private ?TrackUrl $trackUrls = null;

    public function mount(): void
    {
        // The rule lives in the policy (`NotificationPolicy::viewAny`).
        abort_unless(Gate::forUser(Auth::user())->allows('viewAny', DatabaseNotification::class), 403);

        $this->unread = Auth::user()->unreadNotifications()->count();
    }

    /**
     * Re-read the unread count.
     *
     * The caller is either the broadcaster (the account's own
     * channel announced a new notification) or the fallback poll
     * (a deployment without a broadcaster). A higher count means
     * a notification arrived while the user was on another page --
     * the bell lights up.
     */
    public function refreshUnread(): void
    {
        $count = Auth::user()->unreadNotifications()->count();

        if ($count !== $this->unread) {
            $this->unread = $count;

            // The dropdown content has to follow the new count.
            unset($this->recent);
        }
    }

    /**
     * The most recent notifications, newest first.
     *
     * @return Collection<int, DatabaseNotification>
     */
    #[Computed]
    public function recent(): Collection
    {
        /** @var Collection<int, DatabaseNotification> $notifications */
        $notifications = Auth::user()
            ->notifications()
            ->latest('created_at')
            ->limit(self::PREVIEW_COUNT)
            ->get();

        return $notifications;
    }

    /**
     * Mark a single notification as read (used by the dropdown).
     */
    public function markAsRead(string $notificationId): void
    {
        $notification = Auth::user()
            ->notifications()
            ->where('id', $notificationId)
            ->first();

        // The rule lives in the policy (`NotificationPolicy::update`):
        // a notification belongs to ONE account.
        if ($notification !== null && Gate::forUser(Auth::user())->allows('update', $notification)) {
            $notification->markAsRead();
        }

        $this->unread = Auth::user()->unreadNotifications()->count();
        unset($this->recent);
    }

    /**
     * Mark every notification as read (used by the dropdown).
     */
    public function markAllRead(): void
    {
        Auth::user()->unreadNotifications->markAsRead();

        $this->unread = 0;
        unset($this->recent);
    }

    /**
     * The canonical URL of the track a notification refers to,
     * or `null` when the track is gone (the view then renders the
     * title as plain text).
     */
    public function trackUrl(mixed $trackId): ?string
    {
        return ($this->trackUrls ??= new TrackUrl)->for($trackId);
    }

    public function render(): View
    {
        return view('livewire.notifications.bell', [
            'unread' => $this->unread,
            'recent' => $this->recent,
            // With a broadcaster the badge follows the channel; the
            // poll is only the fallback for a deployment without
            // one.
            'liveUpdates' => Reverb::configured(),
        ]);
    }
}
