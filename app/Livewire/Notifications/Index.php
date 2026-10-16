<?php

declare(strict_types=1);

namespace App\Livewire\Notifications;

use App\Models\Track;
use Illuminate\Contracts\View\View;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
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
     * Per-request cache of `Track` lookups
     * by id, used by `trackUrl()` to avoid
     * hitting the DB once per row of the
     * notifications list. The keys are
     * track ids; the values are the URL
     * string when found, or `null` when
     * the track was deleted (so we don't
     * keep re-querying a missing id).
     *
     * @var array<int, string|null>
     */
    private array $trackUrlCache = [];

    public function mount(): void
    {
        if (Auth::id() === null) {
            abort(403);
        }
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
     * model (`$track->user->username` +
     * `$track->slug`) makes both cases
     * work, and also handles a deleted
     * track by returning `null` (the
     * view falls back to a plain text
     * title instead of a broken link).
     */
    public function trackUrl(mixed $trackId): ?string
    {
        if ($trackId === null || $trackId === '') {
            return null;
        }

        $trackId = (int) $trackId;

        if (! array_key_exists($trackId, $this->trackUrlCache)) {
            $track = Track::query()->with('user')->find($trackId);
            $this->trackUrlCache[$trackId] = $track === null
                ? null
                : route('tracks.show', [
                    'user' => $track->user->username,
                    'track' => $track->slug,
                ]);
        }

        return $this->trackUrlCache[$trackId];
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

        if ($notification !== null) {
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
