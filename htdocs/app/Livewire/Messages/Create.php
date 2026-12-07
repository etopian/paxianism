<?php

declare(strict_types=1);

namespace App\Livewire\Messages;

use App\Messaging\Conversation;
use App\Models\MessengerThread;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Start a new conversation at /messages/new.
 *
 * The recipient is picked from a live search over the other users
 * on the site. Choosing one opens (or re-uses) the direct thread
 * with that person and redirects to it.
 *
 * A recipient may also be pre-selected with `?to={username}` --
 * that is what the profile page's "Message" button uses.
 *
 * @property-read Collection<int, User> $results
 * @property-read User|null $recipient
 */
#[Layout('layouts.app')]
#[Title('New message')]
class Create extends Component
{
    /**
     * The search term.
     */
    public string $query = '';

    /**
     * The username of the pre-selected recipient, if any.
     */
    public ?string $to = null;

    /**
     * The number of results returned by the search.
     */
    private const RESULT_LIMIT = 10;

    public function mount(): void
    {
        // The rule lives in the policy (`MessengerThreadPolicy::viewAny`).
        abort_unless(Gate::forUser(Auth::user())->allows('viewAny', MessengerThread::class), 403);

        // The recipient comes in on the QUERY STRING (`?to=ada`),
        // not as a route parameter -- and Livewire only hands
        // route parameters to `mount()`. Read it off the request
        // directly rather than relying on `#[Url]` (whose
        // hydration order relative to `mount()` is not something
        // to depend on).
        $to = request()->query('to');

        if (! is_string($to) || $to === '') {
            return;
        }

        $this->to = $to;

        $recipient = $this->recipientFor($to);

        if ($recipient !== null) {
            $this->open($recipient->id);
        }
    }

    /**
     * The users matching the search term.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function results(): Collection
    {
        /** @var User $user */
        $user = Auth::user();

        $term = trim($this->query);

        if ($term === '') {
            return collect();
        }

        return User::query()
            ->where('id', '!=', $user->id)
            ->where(function ($query) use ($term): void {
                $query->where('username', 'like', $term.'%')
                    ->orWhere('name', 'like', '%'.$term.'%');
            })
            ->orderBy('username')
            ->limit(self::RESULT_LIMIT)
            ->get();
    }

    /**
     * The recipient selected via the `to` query parameter.
     */
    #[Computed]
    public function recipient(): ?User
    {
        if ($this->to === null) {
            return null;
        }

        return $this->recipientFor($this->to);
    }

    /**
     * Look up a recipient by username.
     *
     * The signed-in user is never a valid recipient -- you cannot
     * message yourself.
     */
    private function recipientFor(string $username): ?User
    {
        /** @var User $user */
        $user = Auth::user();

        return User::query()
            ->where('username', $username)
            ->where('id', '!=', $user->id)
            ->first();
    }

    /**
     * Open (or create) the conversation with a user.
     */
    public function open(int $userId): void
    {
        /** @var User $user */
        $user = Auth::user();

        $recipient = User::query()->find($userId);

        abort_if($recipient === null, 404);

        // The rule lives in the policy (`UserPolicy::message`):
        // nobody writes to themselves.
        abort_unless(Gate::forUser($user)->allows('message', $recipient), 403);

        $thread = app(Conversation::class)->between($user, $recipient);

        $this->redirectRoute('messages.show', ['thread' => $thread->id], navigate: true);
    }

    public function render(): View
    {
        return view('livewire.messages.create', [
            'results' => $this->results,
        ]);
    }
}
