<?php

declare(strict_types=1);

namespace App\Models;

use Cmgmyr\Messenger\Models\Participant as BaseParticipant;
use Illuminate\Support\Carbon;

/**
 * A (thread, user) pair -- the join record that carries the
 * `last_read` marker the messenger uses to work out which messages
 * a user has already seen.
 *
 * See `App\Models\MessengerThread` for why the package's models are
 * subclassed.
 *
 * @property int $id
 * @property int $thread_id
 * @property int $user_id
 * @property Carbon|null $last_read
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class MessengerParticipant extends BaseParticipant {}
