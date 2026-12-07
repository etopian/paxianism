<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Authorization for the listens (the play counter).
 *
 * A listen is recorded by the browser, so the id of the track
 * arrives from the client -- the question "may this visit count as a
 * listen of THAT track" is asked about the track, so it lives in
 * `TrackPolicy::listen()`.
 */
class ListenPolicy extends Policy {}
