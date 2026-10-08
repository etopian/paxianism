<?php

declare(strict_types=1);

namespace App\Livewire\Notifications;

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
