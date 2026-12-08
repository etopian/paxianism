<?php

declare(strict_types=1);

use App\Models\Track;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| Here you may register all of the event broadcasting channels that your
| application supports. The given channel authorization callbacks are
| used to check if an authenticated user can listen to the channel.
| The authorization answers are asked from the POLICIES -- the same
| layer that guards the pages -- never from roles read inline.
|
*/

Broadcast::channel('track.{trackId}', function ($user, int $trackId) {
    // `withoutGlobalScopes` on purpose: the channel exists exactly for
    // the processing window, and a track that is still processing (or
    // briefly hidden by a blocked persona) is precisely the one whose
    // manager is listening. The policy decides who the managers are.
    $track = Track::withoutGlobalScopes()->find($trackId);

    if ($track === null) {
        return false;
    }

    return $user->can('broadcast', $track);
});
