<?php

declare(strict_types=1);

namespace Tests\Feature\Broadcasting;

use App\Events\TrackProcessed;
use App\Jobs\ProcessTrackAudio;
use App\Livewire\Tracks\Show as TracksShow;
use App\Models\Track;
use App\Models\User;
use App\Support\Csp;
use App\Support\Reverb;
use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Process\Process;
use Tests\Support\AudioFixture;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The live "your track finished processing" pipeline.
 *
 * The processing job broadcasts `TrackProcessed` on the track's
 * PRIVATE channel (`track.{id}`); the artist's open track page
 * listens for it and re-renders with the waveform, without a reload.
 * The channel is gated by `TrackPolicy::broadcast` -- the persona's
 * managers only -- and the browser connects ONLY when the server
 * injected a BroadcastConfig (signed-in + `BROADCAST_CONNECTION=reverb`),
 * so guests and the test suite never open a socket at all.
 */
class TrackProcessedTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_track_page_subscribes_to_the_channel_for_its_managers(): void
    {
        // The marker (`data-broadcast-track`) is the JS subscription
        // hook. It has to be on the page for the managers of a
        // PROCESSED track too: the "replace the audio" flow sends the
        // track back into the processing state, and the page has to
        // hear the job's broadcast to swap in the new waveform. A
        // guest never gets the marker, so a guest never opens the
        // socket.
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $track = Track::factory()->for($persona)->create(['is_public' => true]);

        $html = (string) Livewire::actingAs($owner)
            ->test(TracksShow::class, ['persona' => $persona, 'track' => $track])
            ->assertOk()
            ->html();

        $this->assertStringContainsString('data-broadcast-track="'.$track->id.'"', $html);

        // A stranger gets no marker. (`actingAs` holds for the
        // rest of the test, so the owner is logged out first.)
        auth()->logout();

        $guestHtml = (string) Livewire::test(TracksShow::class, ['persona' => $persona, 'track' => $track])
            ->assertOk()
            ->html();

        $this->assertStringNotContainsString('data-broadcast-track', $guestHtml);
    }

    public function test_the_event_is_broadcast_on_the_tracks_private_channel(): void
    {
        $recorder = $this->recordBroadcasts();

        $track = Track::factory()->create();

        TrackProcessed::dispatch($track);

        $this->assertCount(1, $recorder->broadcasts);
        [$channels, $event] = $recorder->broadcasts[0];
        $this->assertSame(TrackProcessed::class, $event);
        $this->assertCount(1, $channels);
        $this->assertInstanceOf(PrivateChannel::class, $channels[0]);
        $this->assertSame('private-track.'.$track->id, $channels[0]->name);
    }

    #[Group('RequiresFfmpeg')]
    public function test_the_processing_job_broadcasts_when_the_audio_is_read(): void
    {
        $recorder = $this->recordBroadcasts();
        Storage::fake('tracks');

        $user = User::factory()->create();
        $track = Track::factory()->processing()->for(PersonaTest::personaOf($user))->create();

        // A real, decodable sine wav: the job shells out to ffprobe /
        // ffmpeg exactly as it does after an upload.
        $path = 'audio/'.$track->id.'/take.wav';
        Storage::disk('tracks')->makeDirectory('audio/'.$track->id);
        AudioFixture::sineWav(
            (string) Storage::disk('tracks')->path($path),
            durationSeconds: 1,
        );
        $track->forceFill(['audio_path' => $path])->save();

        $this->skipUnlessFfmpeg();

        (new ProcessTrackAudio($track->id))->handle();

        $track->refresh();
        $this->assertNotNull($track->waveform_path, 'the job completed and wrote the peaks');

        $this->assertCount(1, $recorder->broadcasts);
        [$channels, $event] = $recorder->broadcasts[0];
        $this->assertSame(TrackProcessed::class, $event);
        $this->assertSame('private-track.'.$track->id, $channels[0]->name);
    }

    public function test_only_the_personas_managers_may_auth_the_track_channel(): void
    {
        $this->withBroadcastConnection();

        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();
        $stranger = User::factory()->create();

        $this->actingAs($owner)
            ->postJson('/broadcasting/auth', $this->authPayload($track))
            ->assertOk();

        $this->actingAs($stranger)
            ->postJson('/broadcasting/auth', $this->authPayload($track))
            ->assertForbidden();
    }

    public function test_a_guest_cannot_auth_any_broadcast_channel(): void
    {
        $this->withBroadcastConnection();

        $track = Track::factory()->create();

        $this->postJson('/broadcasting/auth', $this->authPayload($track))
            ->assertForbidden();
    }

    public function test_the_csp_names_the_reverb_socket_only_when_configured(): void
    {
        // Broadcasting off (the test default): the directive must stay
        // tight -- no socket origin at all.
        config(['broadcasting.default' => 'null']);
        $this->assertSame('', Csp::broadcastConnectSrc());

        // The docker deployment: https -> wss on the default port, so
        // the origin needs no explicit port. The app config sits at
        // the DOUBLE-nested path the published config/reverb.php
        // actually uses (reverb.apps.apps.0.*) -- the intuitive
        // reverb.apps.0.* silently returns null and once kept Echo
        // from ever booting.
        config([
            'broadcasting.default' => 'reverb',
            'reverb.apps.apps.0.key' => 'test-key',
            'reverb.apps.apps.0.options.host' => 'ws.paxianism.com',
            'reverb.apps.apps.0.options.port' => 443,
            'reverb.apps.apps.0.options.scheme' => 'https',
        ]);
        $this->assertTrue(Reverb::configured());
        $this->assertSame('wss://ws.paxianism.com', Csp::broadcastConnectSrc());

        // Plain ws (local dev): the port is part of the origin.
        config([
            'reverb.apps.apps.0.options.host' => 'localhost',
            'reverb.apps.apps.0.options.port' => 6001,
            'reverb.apps.apps.0.options.scheme' => 'http',
        ]);
        $this->assertSame('ws://localhost:6001', Csp::broadcastConnectSrc());
    }

    /**
     * Swap the default broadcaster for one that only RECORDS. The
     * framework ships no BroadcastFake, so a broadcast in tests is
     * observed by capturing what the broadcaster is handed.
     */
    private function recordBroadcasts(): RecordingBroadcaster
    {
        $recorder = new RecordingBroadcaster;

        Broadcast::extend('recording', fn () => $recorder);
        // resolve() reads the connection CONFIG first: an extended
        // driver still needs its connections entry, whose 'driver'
        // key selects the custom creator.
        config(['broadcasting.connections.recording' => ['driver' => 'recording']]);
        config(['broadcasting.default' => 'recording']);

        return $recorder;
    }

    /**
     * Point the framework at the reverb broadcaster with signing
     * credentials, without needing a real server: the auth endpoint
     * only verifies the session + runs the channel closure. The
     * channel definitions are loaded AFTER the swap, mirroring the
     * production boot order (there `BROADCAST_CONNECTION=reverb` is
     * already set when `routes/channels.php` is loaded, so the
     * closures register on the reverb broadcaster that serves the
     * auth endpoint -- with the test default they would land on the
     * null broadcaster and the endpoint could never see them).
     */
    private function withBroadcastConnection(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => '1000001',
        ]);

        require base_path('routes/channels.php');
    }

    /**
     * The body Echo sends when it subscribes to a private channel.
     *
     * @return array<string, string>
     */
    private function authPayload(Track $track): array
    {
        return [
            'channel_name' => 'private-track.'.$track->id,
            'socket_id' => '1234.5678',
        ];
    }

    private function skipUnlessFfmpeg(): void
    {
        $probe = new Process([
            (string) config('media.ffmpeg.ffprobe_binary', 'ffprobe'),
            '-version',
        ]);
        $probe->run();

        if (! $probe->isSuccessful()) {
            $this->markTestSkipped('ffprobe not on PATH; install ffmpeg to run the processing broadcast test.');
        }
    }
}

/**
 * A broadcaster that keeps every broadcast around for assertions.
 */
class RecordingBroadcaster extends Broadcaster
{
    /** @var array<int, array{0: array<int, mixed>, 1: string, 2: array<string, mixed>}> */
    public array $broadcasts = [];

    public function auth($request)
    {
        throw new AccessDeniedHttpException('recording broadcaster does not authenticate');
    }

    public function validAuthenticationResponse($request, $result)
    {
        return $result;
    }

    public function broadcast(array $channels, $event, array $payload = []): void
    {
        $this->broadcasts[] = [$channels, $event, $payload];
    }
}
