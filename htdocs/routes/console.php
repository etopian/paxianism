<?php

use App\Models\TeamInvitation;
use Illuminate\Support\Facades\Schedule;

Schedule::call(function () {
    TeamInvitation::query()
        ->whereNotNull('expires_at')
        ->where('expires_at', '<', now())
        ->delete();
})->daily()->description('Delete expired team invitations');

// A scheduled track is stored as private and flips to public when
// its release time arrives. The command runs every minute so a
// track goes live on time.
Schedule::command('tracks:publish-scheduled')
    ->everyMinute()
    ->withoutOverlapping()
    ->description('Publish the tracks whose scheduled release time has arrived');
