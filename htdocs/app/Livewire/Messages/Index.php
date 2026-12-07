<?php

declare(strict_types=1);

namespace App\Livewire\Messages;

use App\Messaging\Conversation;
use App\Models\MessengerThread;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The inbox at /messages.
 *
 * Lists every conversation the signed-in user takes part in, most
 * recently active first, with a preview of the last message and an
 * unread marker.
 *
 * The list itself comes from `App\Messaging\Conversation` -- the
 * `cmgmyr/messenger` package ships the models but no queries, so
 * the query lives in one place instead of being spread over the
 * views.
 *
 * @property-read LengthAwarePaginator<int, MessengerThread&object{pivot: Pivot}> $threads
 */
#[Layout('layouts.app')]
#[Title('Messages')]
class Index extends Component
{
    use WithPagination;

    private const PER_PAGE = 20;

    public function mount(): void
    {
        // The rule lives in the policy (`MessengerThreadPolicy::viewAny`).
        abort_unless(Gate::forUser(Auth::user())->allows('viewAny', MessengerThread::class), 403);
    }

    /**
     * @return LengthAwarePaginator<int, MessengerThread&object{pivot: Pivot}>
     */
    #[Computed]
    public function threads(): LengthAwarePaginator
    {
        /** @var User $user */
        $user = Auth::user();

        return app(Conversation::class)
            ->forUser($user)
            ->paginate(self::PER_PAGE);
    }

    /**
     * The title shown for a thread -- the other person's name for
     * a direct conversation.
     */
    public function title(MessengerThread $thread): string
    {
        /** @var User $user */
        $user = Auth::user();

        return app(Conversation::class)->title($thread, $user);
    }

    /**
     * Whether the thread has unread messages.
     */
    public function isUnread(MessengerThread $thread): bool
    {
        /** @var User $user */
        $user = Auth::user();

        return app(Conversation::class)->isUnread($thread, $user);
    }

    public function render(): View
    {
        return view('livewire.messages.index', [
            'threads' => $this->threads,
        ]);
    }
}
