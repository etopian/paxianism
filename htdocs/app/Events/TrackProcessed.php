<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Track;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The background job finished reading the audio: the track has its
 * duration and its waveform peaks.
 *
 * Broadcast on the track's PRIVATE channel the moment the processing
 * job succeeds (`ShouldBroadcastNow` -- the notification is only
 * useful in the next few seconds, while the artist is still sitting
 * on the "still processing" page the upload redirected them to), so
 * the artist's browser can pull the fresh page without a manual
 * reload and see the waveform appear.
 *
 * The channel is private and gated by `TrackPolicy::broadcast` (the
 * persona's managers only) -- the event says nothing a stranger
 * should hear, and guests never subscribe.
 */
final class TrackProcessed implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    /**
     * Create a new event instance.
     */
    public function __construct(public Track $track)
    {
        //
    }

    /**
     * The track's private channel.
     *
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('track.'.$this->track->id),
        ];
    }

    /**
     * The payload is only a marker: the listener re-fetches the page
     * component, which reads the fresh `waveform_path` itself.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'id' => $this->track->id,
            'slug' => $this->track->slug,
        ];
    }
}
