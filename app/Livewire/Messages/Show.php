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
        abort_if(Auth::id() === null, 403);

        /** @var User $user */
        $user = Auth::user();

        // A non-participant gets a 404 -- the conversation is not
        // theirs to know about.
        abort_unless($thread->hasParticipant($user->id), 404);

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

    public function render(): View
    {
        return view('livewire.messages.show', [
            'messages' => $this->messages,
        ]);
    }
}
