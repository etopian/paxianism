<?php

declare(strict_types=1);

namespace App\Models;

use Cmgmyr\Messenger\Models\Message as BaseMessage;
use Illuminate\Support\Carbon;

/**
 * A single message inside a conversation.
 *
 * See `App\Models\MessengerThread` for why the package's models are
 * subclassed.
 *
 * @property int $id
 * @property int $thread_id
 * @property int $user_id
 * @property string $body
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class MessengerMessage extends BaseMessage {}
