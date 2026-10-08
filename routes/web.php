<?php

use App\Http\Controllers\AudioStreamController;
use App\Http\Middleware\EnsureTeamMembership;
use App\Livewire\Tracks\Show as TrackShow;
use App\Livewire\Tracks\Upload;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::prefix('{current_team}')
    ->middleware(['auth', 'verified', EnsureTeamMembership::class])
    ->group(function () {
        Route::view('dashboard', 'dashboard')->name('dashboard');
    });

// Music (SoundCloud MVP). User-scoped top-level routes — they do not
// conflict with the team-scoped group above, which uses slug-based
// {current_team} URLs.
Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/upload', Upload::class)->name('tracks.upload');
    Route::get('/track/{track:slug}', TrackShow::class)->name('tracks.show');
});

// Audio streaming is intentionally outside the auth+verified middleware
// group: the controller enforces its own visibility rules (public tracks
// stream to anyone, private tracks 404 to non-owners). Keeping it
// middleware-free lets `Range:` clients (browsers, WaveSurfer.js) hit it
// without an auth cookie for public tracks.
Route::get('/audio/{track:slug}', [AudioStreamController::class, 'show'])
    ->name('audio.stream');

require __DIR__.'/settings.php';
