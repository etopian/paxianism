<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Track;
use Illuminate\Console\Command;

/**
 * Publishes the tracks whose scheduled release time has arrived.
 *
 * A scheduled track is stored as PRIVATE (`is_public = false`)
 * with a `scheduled_release_at` stamp, so it does not leak through
 * any of the `where('is_public', true)` queries in the app while
 * it waits. This command flips the due ones to public.
 *
 * It is meant to run every minute:
 *
 *     php artisan tracks:publish-scheduled
 */
class PublishScheduledTracks extends Command
{
    /**
     * @var string
     */
    protected $signature = 'tracks:publish-scheduled';

    /**
     * @var string
     */
    protected $description = 'Publish the tracks whose scheduled release time has arrived';

    public function handle(): int
    {
        // A scheduled track that is still being processed has to be
        // published as well, so the `processed` global scope is
        // dropped here.
        $due = Track::withoutGlobalScope('processed')->withoutGlobalScope('persona_not_blocked')
            ->where('is_public', false)
            ->whereNotNull('scheduled_release_at')
            ->where('scheduled_release_at', '<=', now())
            ->get();

        foreach ($due as $track) {
            $track->is_public = true;
            $track->save();
        }

        $this->info(sprintf('Published %d scheduled track(s).', $due->count()));

        return self::SUCCESS;
    }
}
