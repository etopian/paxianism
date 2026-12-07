<?php

declare(strict_types=1);

namespace App\Messaging;

use App\Models\MessengerMessage;
use App\Models\MessengerThread;
use App\Models\User;
use Cmgmyr\Messenger\Models\Models;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Conversation helpers built on top of the `cmgmyr/messenger`
 * models.
 *
 * The package ships the models and the relations but no queries of
 * its own -- everything above them (finding a 1:1 thread, listing
 * an inbox, counting unread messages) is application logic, so it
 * lives here rather than being spread across the Livewire
 * components.
 *
 * The package's own table names are resolved through
 * `Models::table()` so a custom `messenger.*_table` config keeps
 * working.
 */
final class Conversation
{
    /**
     * How long after posting a message may ALWAYS be deleted by
     * its sender, even if the recipient has already read it.
     */
    public const DELETE_WINDOW_MINUTES = 10;

    /**
     * The threads a user takes part in, most recently active
     * first.
     *
     * The query carries three things the inbox needs:
     *
     *   - `last_read` on the pivot, so the view can tell a read
     *     thread from an unread one without a query per row.
     *   - the participants, eager loaded.
     *   - `last_message_body`, a correlated subquery for the
     *     preview line. Fetching it per thread would be an N+1.
     *
     * @return BelongsToMany<MessengerThread, User>
     */
    public function forUser(User $user): BelongsToMany
    {
        return $user->threads()
            ->withPivot('last_read')
            ->with('users')
            ->addSelect([
                'last_message_body' => MessengerMessage::query()
                    ->select('body')
                    ->whereColumn(
                        Models::table('messages').'.thread_id',
                        Models::table('threads').'.id',
                    )
                    ->orderByDesc(Models::table('messages').'.created_at')
                    ->limit(1),
            ])
            ->orderByDesc(Models::table('threads').'.updated_at');
    }

    /**
     * Find the direct thread between two users, or start one.
     *
     * Re-using the existing thread is what stops a conversation
     * from fragmenting into a dozen near-identical ones.
     */
    public function between(User $from, User $to): MessengerThread
    {
        $thread = MessengerThread::between([$from->id, $to->id])->first();

        if ($thread !== null) {
            return $thread;
        }

        $thread = MessengerThread::create(['subject' => null]);
        $thread->addParticipant([$from->id, $to->id]);

        return $thread;
    }

    /**
     * The other people in a thread, from the point of view of
     * `$user`.
     *
     * @return Collection<int, User>
     */
    public function counterparts(MessengerThread $thread, User $user): Collection
    {
        /** @var Collection<int, User> $participants */
        $participants = $thread->participantUsers();

        return $participants
            ->filter(fn (User $participant): bool => $participant->id !== $user->id)
            ->values();
    }

    /**
     * The name to show for a thread.
     *
     * A direct conversation shows the other person's name; a
     * group thread (the schema allows it) falls back to the
     * subject, and a thread with no subject falls back to a
     * generic label.
     */
    public function title(MessengerThread $thread, User $user): string
    {
        $counterparts = $this->counterparts($thread, $user);

        if ($counterparts->isNotEmpty()) {
            return $counterparts->pluck('name')->join(', ');
        }

        return $thread->subject ?: __('Conversation');
    }

    /**
     * Whether the thread has messages the user has not seen.
     *
     * Mirrors the package's `Thread::isUnread()` but reads the
     * `last_read` column straight off the pivot, so the inbox
     * does not have to query the participant row per thread.
     */
    public function isUnread(MessengerThread $thread, User $user): bool
    {
        $lastRead = $thread->pivot->last_read ?? null;

        if ($lastRead === null) {
            return true;
        }

        return $thread->updated_at->gt($lastRead);
    }

    /**
     * The number of messages the user has not read.
     *
     * This is what the header badge shows.
     */
    public function unreadCount(User $user): int
    {
        return $user->unreadMessagesCount();
    }

    /**
     * The newest message somebody else sent to the user.
     *
     * This is what the header notification shows when the unread
     * count goes up: who wrote it and what they wrote.
     *
     * The author is looked up by id instead of through the
     * package's `user()` relation -- that relation carries no
     * generics, so static analysis only knows it returns a plain
     * `Model`.
     *
     * @return array{actor_id: int, actor_name: string, actor_username: string, body: string, thread_id: int}|null
     */
    public function latestArrival(User $user): ?array
    {
        $threadIds = $user->threads()->pluck(Models::table('threads').'.id');

        if ($threadIds->isEmpty()) {
            return null;
        }

        $message = MessengerMessage::query()
            ->whereIn('thread_id', $threadIds)
            ->where('user_id', '!=', $user->id)
            ->latest('created_at')
            ->first();

        if ($message === null) {
            return null;
        }

        $author = User::query()->find($message->user_id);

        if ($author === null) {
            return null;
        }

        return [
            'actor_id' => $author->id,
            'actor_name' => $author->name,
            'actor_username' => $author->username,
            'body' => Str::limit($message->body, 140),
            'thread_id' => $message->thread_id,
            // Accounts have no avatar: the message surface shows
            // initials, computed by the consumer from `actor_name`.
        ];
    }

    /**
     * Whether the user may delete the given message.
     *
     * The rule has two halves, and EITHER one is enough:
     *
     *   - the message is the CALLER's own AND nobody else in the
     *     thread has seen it yet (deleting it then removes it
     *     before it was ever read), OR
     *   - it was posted less than `DELETE_WINDOW_MINUTES` ago
     *     (the WhatsApp-style grace period: taking back a message
     *     the other person may have just read).
     *
     * Already-deleted messages are never deletable again.
     */
    public function canBeDeleted(MessengerMessage $message, MessengerThread $thread, User $user): bool
    {
        if ((int) $message->user_id !== (int) $user->id) {
            return false;
        }

        if ($message->trashed()) {
            return false;
        }

        if ($message->created_at->gt(now()->subMinutes(self::DELETE_WINDOW_MINUTES))) {
            return true;
        }

        return ! $this->hasBeenSeen($message, $thread);
    }

    /**
     * Whether anybody OTHER than the sender has read the message.
     *
     * A participant's `last_read` marker is written when they open
     * the thread (`Thread::markAsRead`), so a message counts as
     * seen once a recipient's marker has passed its timestamp. The
     * sender's own marker (replying marks the sender read) does
     * not count.
     */
    public function hasBeenSeen(MessengerMessage $message, MessengerThread $thread): bool
    {
        $reads = $thread->participants()
            ->where('user_id', '!=', $message->user_id)
            ->pluck('last_read');

        return $reads->contains(
            fn ($lastRead): bool => $lastRead !== null && Carbon::parse($lastRead)->gte($message->created_at),
        );
    }

    /**
     * Restrict a message query to the ones a user has not read in
     * a given thread.
     *
     * @param  Builder<MessengerMessage>  $query
     * @return Builder<MessengerMessage>
     */
    public function scopeUnreadInThread(Builder $query, MessengerThread $thread, User $user): Builder
    {
        $lastRead = $thread->participants()->where('user_id', $user->id)->value('last_read');

        return $query
            ->where('user_id', '!=', $user->id)
            ->when(
                $lastRead === null,
                fn (Builder $q) => $q,
                fn (Builder $q) => $q->where('created_at', '>', $lastRead),
            );
    }
}
