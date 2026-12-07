<?php

declare(strict_types=1);

namespace App\Livewire\Messages;

use App\Messaging\Conversation;
use App\Models\MessengerMessage;
use App\Models\MessengerThread;
use App\Models\User;
use App\Notifications\MessageReceived;
use App\Support\Throttle;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * A single conversation at /messages/{thread}.
 *
 * Shows the message history and a reply box. Opening the thread
 * marks it as read for the signed-in user, which is what clears
 * the unread badge in the header.
 *
 * The user MUST be a participant: a thread that does not include
 * them is a 404, not a 403 -- the thread does not exist as far as
 * they are concerned.
 *
 * @property-read Collection<int, MessengerMessage> $messages
 * @property-read array<int, int> $deletableIds
 * @property-read string $title
 * @property-read Collection<int, User> $participants
 */
#[Layout('layouts.app')]
#[Title('Conversation')]
class Show extends Component
{
    #[Locked]
    public MessengerThread $thread;

    /**
     * The reply body.
     */
    public string $body = '';

    /**
     * The maximum number of messages rendered, newest last.
     */
    private const MESSAGE_LIMIT = 100;

    public function mount(MessengerThread $thread): void
    {
        // The rule lives in the policy (`MessengerThreadPolicy::viewAny`).
        abort_unless(Gate::forUser(Auth::user())->allows('viewAny', MessengerThread::class), 403);

        /** @var User $user */
        $user = Auth::user();

        // A non-participant gets a 404 -- the conversation is not
        // theirs to know about. The rule lives in the policy
        // (`MessengerThreadPolicy::view`).
        abort_unless(Gate::forUser($user)->allows('view', $thread), 404);

        $this->thread = $thread;

        // Opening the conversation marks it read. That is what
        // clears the header badge.
        $thread->markAsRead($user->id);
    }

    /**
     * The message history, oldest first.
     *
     * @return Collection<int, MessengerMessage>
     */
    #[Computed]
    public function messages(): Collection
    {
        /** @var Collection<int, MessengerMessage> $messages */
        $messages = MessengerMessage::query()
            ->where('thread_id', $this->thread->id)
            ->with('user')
            ->orderByDesc('created_at')
            ->limit(self::MESSAGE_LIMIT)
            ->get()
            ->reverse()
            ->values();

        return $messages;
    }

    /**
     * The title shown at the top of the conversation.
     */
    #[Computed]
    public function title(): string
    {
        /** @var User $user */
        $user = Auth::user();

        return app(Conversation::class)->title($this->thread, $user);
    }

    /**
     * Which of the loaded messages the signed-in user may delete.
     *
     * A message is deletable while nobody else has seen it, or up
     * to `Conversation::DELETE_WINDOW_MINUTES` after it was posted
     * (see `Conversation::canBeDeleted()`). The view only renders
     * the delete button for these ids -- and the action re-checks
     * the same rule on the server, so a stale button (the window
     * closed while the page was open) deletes nothing.
     *
     * @return array<int, int>
     */
    #[Computed]
    public function deletableIds(): array
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return [];
        }

        $ids = [];

        foreach ($this->messages as $message) {
            // The rule lives in the policy
            // (`MessengerMessagePolicy::delete`).
            if (Gate::forUser($user)->allows('delete', $message)) {
                $ids[] = (int) $message->id;
            }
        }

        return $ids;
    }

    /**
     * The other people in the conversation.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function participants(): Collection
    {
        /** @var User $user */
        $user = Auth::user();

        return app(Conversation::class)->counterparts($this->thread, $user);
    }

    /**
     * Post a reply.
     */
    public function reply(): void
    {
        $validated = $this->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        /** @var User $user */
        $user = Auth::user();

        // The rule lives in the policy (`MessengerThreadPolicy::reply`):
        // only a participant may write in the conversation.
        abort_unless(Gate::forUser($user)->allows('reply', $this->thread), 403);

        // Rate limit: 20 messages a minute per user.
        Throttle::hit('messages:'.$user->id, 20, 60);

        MessengerMessage::create([
            'thread_id' => $this->thread->id,
            'user_id' => $user->id,
            'body' => $validated['body'],
        ]);

        // The sender has, by definition, read their own message.
        $this->thread->markAsRead($user->id);

        // Tell the other people in the conversation. The header
        // notification is live (the message icon polls), this is
        // the persistent record -- it shows up on the
        // notifications page and survives the pop-up being
        // dismissed.
        foreach ($this->participants as $recipient) {
            $recipient->notify(new MessageReceived(
                actor: $user,
                thread: $this->thread,
                excerpt: Str::limit($validated['body'], 140),
            ));
        }

        $this->body = '';

        $this->dispatch('message-sent');

        // The thread's `updated_at` moved (messages touch it), so
        // the list has to be re-rendered.
        unset($this->messages);
    }

    /**
     * Delete one of MY messages from the conversation.
     *
     * The message is SOFT deleted (the package's `Message` model
     * has `SoftDeletes` and the table a `deleted_at` column), so
     * the row survives but disappears from every read: this
     * thread's history, the inbox's preview line and the header
     * notification all read through the model, and the model's
     * default scope excludes soft-deleted rows.
     *
     * THE WINDOW: a message may only be deleted while nobody else
     * has seen it, or up to `Conversation::DELETE_WINDOW_MINUTES`
     * (10) after it was posted. The check is `Conversation::
     * canBeDeleted()` -- the same rule the view uses to render the
     * button, and the server is what decides: a stale button (the
     * window closed while the page sat open) is a silent no-op.
     *
     * Two further server-side guards -- a hand-crafted Livewire
     * call is not a click:
     *
     *   - the id must belong to THIS thread (an id from another
     *     conversation is not ours to touch),
     *   - the message must be the CALLER's own (nobody deletes
     *     somebody else's words).
     */
    public function deleteMessage(int $messageId): void
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return;
        }

        $message = MessengerMessage::query()
            ->where('thread_id', $this->thread->id)
            ->find($messageId);

        // Not from this thread, already gone, or somebody else's
        // message: nothing to do.
        if ($message === null || (int) $message->user_id !== (int) $user->id) {
            return;
        }

        // Seen by a recipient AND older than the window: the
        // message is locked now. The rule lives in the policy
        // (`MessengerMessagePolicy::delete`).
        if (! Gate::forUser($user)->allows('delete', $message)) {
            return;
        }

        // Rate limit: 30 deletions a minute per user.
        Throttle::hit('message-deletes:'.$user->id, 30, 60);

        $message->delete();

        // The list and the deletable ids are computed properties;
        // drop both caches so the re-render reads them again.
        unset($this->messages, $this->deletableIds);
    }

    public function render(): View
    {
        return view('livewire.messages.show', [
            'messages' => $this->messages,
        ]);
    }
}
