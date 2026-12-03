<?php

use App\Models\MessengerMessage;
use App\Models\MessengerParticipant;
use App\Models\MessengerThread;
use App\Models\User;

return [

    /*
    |--------------------------------------------------------------------------
    | User Model
    |--------------------------------------------------------------------------
    |
    | The model the messenger resolves when it needs to hydrate the
    | author of a message or a thread participant. It defaults to the
    | app's configured auth model, but it is pinned here explicitly
    | so the messenger never has to guess.
    |
    */

    'user_model' => User::class,

    /*
    |--------------------------------------------------------------------------
    | Messenger Models
    |--------------------------------------------------------------------------
    |
    | The package's models are subclassed in `App\Models` so they
    | carry the column PHPDoc PHPStan (and IDEs) need. The package
    | documents swapping them through these config keys -- see
    | `Cmgmyr\Messenger\Models\Models::setThreadModel()`.
    |
    */

    'message_model' => MessengerMessage::class,

    'participant_model' => MessengerParticipant::class,

    'thread_model' => MessengerThread::class,

    /**
     * Define custom database table names - without prefixes.
     */
    'messages_table' => null,

    'participants_table' => null,

    'threads_table' => null,

];
