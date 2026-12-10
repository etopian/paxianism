<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Actions\RecordListen;
use App\Livewire\Player\GlobalPlayer;
use App\Models\Listen;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

class RecordListenTest extends TestCase
{
    use RefreshDatabase;

    public function test_records_a_listen_for_an_authed_user(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->create();

        $this->actingAs($user);
        app(RecordListen::class)->record($track);

        $this->assertSame(1, Listen::query()->where('user_id', $user->id)->count());
        $this->assertSame(1, $track->fresh()->plays_count);
    }

    public function test_dedupes_repeat_listens_from_the_same_user(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->create();

        $this->actingAs($user);
        app(RecordListen::class)->record($track);
        app(RecordListen::class)->record($track);
        app(RecordListen::class)->record($track);

        $this->assertSame(1, Listen::query()->where('user_id', $user->id)->count());
        $this->assertSame(1, $track->fresh()->plays_count);
    }

    public function test_records_a_listen_for_an_anonymous_user_via_session_token(): void
    {
        $track = Track::factory()->create();

        $request = Request::create('/', 'POST', [], [], [], [
            'REMOTE_ADDR' => '203.0.113.1',
            'HTTP_USER_AGENT' => 'TestAgent/1.0',
        ]);

        app(RecordListen::class)->record($track, $request);

        $this->assertSame(1, Listen::query()->whereNull('user_id')->count());
        $this->assertSame(1, $track->fresh()->plays_count);
    }

    public function test_dedupes_anonymous_listens_by_ip_plus_user_agent(): void
    {
        $track = Track::factory()->create();

        $request1 = Request::create('/', 'POST', [], [], [], [
            'REMOTE_ADDR' => '203.0.113.1',
            'HTTP_USER_AGENT' => 'TestAgent/1.0',
        ]);
        $request2 = Request::create('/', 'POST', [], [], [], [
            'REMOTE_ADDR' => '203.0.113.1',
            'HTTP_USER_AGENT' => 'TestAgent/1.0',
        ]);

        app(RecordListen::class)->record($track, $request1);
        app(RecordListen::class)->record($track, $request2);

        $this->assertSame(1, Listen::query()->whereNull('user_id')->count());
        $this->assertSame(1, $track->fresh()->plays_count);
    }

    public function test_different_user_agents_get_deduped_separately(): void
    {
        $track = Track::factory()->create();

        $iphone = Request::create('/', 'POST', [], [], [], [
            'REMOTE_ADDR' => '203.0.113.1',
            'HTTP_USER_AGENT' => 'iPhone',
        ]);
        $android = Request::create('/', 'POST', [], [], [], [
            'REMOTE_ADDR' => '203.0.113.1',
            'HTTP_USER_AGENT' => 'Android',
        ]);

        app(RecordListen::class)->record($track, $iphone);
        app(RecordListen::class)->record($track, $android);

        $this->assertSame(2, Listen::query()->whereNull('user_id')->count());
        $this->assertSame(2, $track->fresh()->plays_count);
    }

    public function test_records_for_each_user_on_the_same_track(): void
    {
        $track = Track::factory()->create();
        $a = User::factory()->create();
        $b = User::factory()->create();

        $this->actingAs($a);
        app(RecordListen::class)->record($track);

        $this->actingAs($b);
        app(RecordListen::class)->record($track);

        $this->assertSame(2, Listen::query()->where('track_id', $track->id)->count());
        $this->assertSame(2, $track->fresh()->plays_count);
    }

    public function test_threshold_constant_is_30_seconds(): void
    {
        $this->assertSame(30, RecordListen::DEDUPE_THRESHOLD_SECONDS);
    }

    /**
     * The counter used to dedupe "once ever": a listener who played
     * a track once could never move its number again. A replay
     * AFTER the window counts again.
     */
    public function test_a_replay_after_the_window_counts_again(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->create();

        $this->actingAs($user);
        app(RecordListen::class)->record($track);

        // The first listen is older than the window now.
        Listen::query()
            ->where('track_id', $track->id)
            ->update(['played_at' => now()->subSeconds(RecordListen::DEDUPE_WINDOW_SECONDS + 60)]);

        app(RecordListen::class)->record($track);

        $this->assertSame(2, Listen::query()->where('track_id', $track->id)->count());
        $this->assertSame(2, $track->fresh()->plays_count);
    }

    public function test_the_window_is_thirty_minutes(): void
    {
        $this->assertSame(1800, RecordListen::DEDUPE_WINDOW_SECONDS);
    }

    public function test_record_play_returns_the_new_play_count(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->create();

        $this->actingAs($user);

        $player = Livewire::test(GlobalPlayer::class)->instance();

        // The first play counts; the second one is inside the
        // window, so it does not count again -- and the answer is
        // the count the server holds, so the card can show it.
        $this->assertSame(1, $player->recordPlay($track->id));
        $this->assertSame(1, $player->recordPlay($track->id));
    }

    /**
     * The card shows the count the server holds, and follows a play
     * without a reload.
     */
    public function test_the_card_shows_the_play_count(): void
    {
        $user = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($user))->create(['plays_count' => 7]);

        // The stream shows the latest public tracks.
        $html = $this->actingAs($user)->get(route('stream.index'))->assertOk()->getContent();

        $this->assertStringContainsString('data-test="track-card-soundcloud-plays"', $html);
        $this->assertStringContainsString('playCount: 7', $html);
    }

    public function test_global_player_can_record_via_wire(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->create();

        $this->actingAs($user);

        Livewire::test(GlobalPlayer::class)
            ->call('recordPlay', $track->id)
            ->assertHasNoErrors();

        $this->assertSame(1, $track->fresh()->plays_count);
    }
}
