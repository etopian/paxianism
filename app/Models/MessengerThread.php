<?php

declare(strict_types=1);

namespace App\Models;

use Cmgmyr\Messenger\Models\Thread as BaseThread;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * A conversation thread.
 *
 * The `cmgmyr/messenger` package ships `Thread`, `Participant` and
 * `Message` as plain Eloquent models with no PHPDoc, so neither
 * PHPStan nor an IDE can see their columns. The package documents
 * swapping its models through the `messenger.*_model` config keys
 * (see `Models::setThreadModel()`), which is exactly what this
 * class is for: it adds the type information the rest of the app
 * needs without touching the vendor code.
 *
 * @property int $id
 * @property string|null $subject
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class MessengerThread extends BaseThread
{
    /**
     * The other participants in the thread.
     *
     * The package's `users` relation is a `belongsToMany` without
     * generics, so it is queried directly here to get a typed
     * collection back.
     *
     * @return Collection<int, User>
     */
    public function participantUsers(): Collection
    {
        /** @var Collection<int, User> $users */
        $users = User::query()
            ->whereIn('id', $this->participants()->pluck('user_id'))
            ->get();

        return $users;
    }
}
