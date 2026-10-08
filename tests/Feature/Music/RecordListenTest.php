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
use Tests\TestCase;

class RecordListenTest extends TestCase
{
    use RefreshDatabase;

    public function test_records_a_listen_for_an_authed_user(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->create();

        $this->actingAs($user);
        (new RecordListen)->record($track);

        $this->assertSame(1, Listen::query()->where('user_id', $user->id)->count());
        $this->assertSame(1, $track->fresh()->plays_count);
    }

    public function test_dedupes_repeat_listens_from_the_same_user(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->create();

        $this->actingAs($user);
        (new RecordListen)->record($track);
        (new RecordListen)->record($track);
        (new RecordListen)->record($track);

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

        (new RecordListen)->record($track, $request);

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

        (new RecordListen)->record($track, $request1);
        (new RecordListen)->record($track, $request2);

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

        (new RecordListen)->record($track, $iphone);
        (new RecordListen)->record($track, $android);

        $this->assertSame(2, Listen::query()->whereNull('user_id')->count());
        $this->assertSame(2, $track->fresh()->plays_count);
    }

    public function test_records_for_each_user_on_the_same_track(): void
    {
        $track = Track::factory()->create();
        $a = User::factory()->create();
        $b = User::factory()->create();

        $this->actingAs($a);
        (new RecordListen)->record($track);

        $this->actingAs($b);
        (new RecordListen)->record($track);

        $this->assertSame(2, Listen::query()->where('track_id', $track->id)->count());
        $this->assertSame(2, $track->fresh()->plays_count);
    }

    public function test_threshold_constant_is_30_seconds(): void
    {
        $this->assertSame(30, RecordListen::DEDUPE_THRESHOLD_SECONDS);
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
