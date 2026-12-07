<?php

declare(strict_types=1);

namespace App\Livewire\Notifications;

use App\Support\TrackUrl;
use Illuminate\Contracts\View\View;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

/**
 * Full notifications page at /notifications. Reads from the
 * `notifications` table (Database channel) and renders them in
 * reverse chronological order. `markAllRead()` is a one-click
 * action.
 *
 * @property-read LengthAwarePaginator<int, DatabaseNotification> $notifications
 * @property-read int $unreadCount
 */
#[Layout('layouts.app')]
#[Title('Notifications')]
class Index extends Component
{
    use WithoutUrlPagination, WithPagination;

    private const PER_PAGE = 25;

    /**
     * The per-request cache of track lookups used by
     * `trackUrl()`. Private on purpose: Livewire only hydrates
     * the public properties, so this is empty again on the next
     * request (which is exactly the cache lifetime we want).
     */
    private ?TrackUrl $trackUrls = null;

    public function mount(): void
    {
        // The rule lives in the policy (`NotificationPolicy::viewAny`).
        abort_unless(Gate::forUser(Auth::user())->allows('viewAny', DatabaseNotification::class), 403);
    }

    /**
     * @return LengthAwarePaginator<int, DatabaseNotification>
     */
    #[Computed]
    public function notifications(): LengthAwarePaginator
    {
        return Auth::user()
            ->notifications()
            ->latest('created_at')
            ->paginate(self::PER_PAGE);
    }

    #[Computed]
    public function unreadCount(): int
    {
        return Auth::user()->unreadNotifications()->count();
    }

    /**
     * Build the canonical URL for the
     * track referenced by a notification,
     * or `null` if the track was deleted.
     *
     * The notification payload stores
     * `track_id`, `track_slug`, and
     * `track_title` (and, in newer
     * notifications, `track_owner_username`).
     * The view used to compose the URL from
     * the stored slug + stored owner
     * username, which broke two ways:
     *
     *   1. **Old notifications** sent
     *      before the data was extended
     *      don't have
     *      `track_owner_username` -- the
     *      view's `?? ''` fallback
     *      produced an empty string and
     *      Laravel's URL generator threw
     *      a `UrlGenerationException`
     *      ("Missing required parameter
     *      [user]"), turning the entire
     *      /notifications page into a
     *      500.
     *   2. **Username renames**: if the
     *      track owner later changed
     *      their username, the stored
     *      `track_owner_username` would
     *      point at the OLD slug, which
     *      no longer resolves.
     *
     * Looking the track up by id and
     * composing the URL from the live
     * model (the persona's slug +
     * `$track->slug`) makes both cases
     * work, and also handles a deleted
     * track by returning `null` (the
     * view falls back to a plain text
     * title instead of a broken link).
     */
    public function trackUrl(mixed $trackId): ?string
    {
        // The cache lives in a private property, so it is created
        // fresh for every request (Livewire re-instantiates the
        // component and only hydrates the PUBLIC properties).
        // That is what makes a renamed owner or a re-slugged
        // track resolve on the next render.
        return ($this->trackUrls ??= new TrackUrl)->for($trackId);
    }

    public function markAllRead(): void
    {
        Auth::user()->unreadNotifications->markAsRead();
    }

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
    }

    public function render(): View
    {
        return view('livewire.notifications.index', [
            'notifications' => $this->notifications,
            'unreadCount' => $this->unreadCount,
        ]);
    }
}
