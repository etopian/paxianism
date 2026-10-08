<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Actions\DeleteTrack;
use App\Models\Track;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AudioFixture;
use Tests\TestCase;

class DeleteTrackTest extends TestCase
{
    use RefreshDatabase;

    private function makeTrack(User $user): Track
    {
        $track = Track::factory()->for($user)->create([
            'audio_path' => 'tracks/delete-'.$user->id.'.wav',
            'mime_type' => 'audio/wav',
        ]);

        Storage::disk('public')->makeDirectory(dirname($track->audio_path));
        AudioFixture::sineWav(Storage::disk('public')->path($track->audio_path));

        return $track;
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(Storage::disk('public')->path('tracks'));
        File::deleteDirectory(Storage::disk('public')->path('audio'));
        parent::tearDown();
    }

    public function test_owner_can_delete_track(): void
    {
        $user = User::factory()->create();
        $track = $this->makeTrack($user);

        $this->actingAs($user);
        (new DeleteTrack)->delete($track);

        $this->assertDatabaseMissing('tracks', ['id' => $track->id]);
        $this->assertFalse(Storage::disk('public')->exists($track->audio_path));
    }

    public function test_non_owner_cannot_delete(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $track = $this->makeTrack($owner);

        $this->actingAs($other);

        $this->expectException(AuthorizationException::class);
        (new DeleteTrack)->delete($track);

        $this->assertDatabaseHas('tracks', ['id' => $track->id]);
    }

    public function test_guest_cannot_delete(): void
    {
        $owner = User::factory()->create();
        $track = $this->makeTrack($owner);

        $this->expectException(AuthorizationException::class);
        (new DeleteTrack)->delete($track);

        $this->assertDatabaseHas('tracks', ['id' => $track->id]);
    }

    public function test_user_tracks_count_decrements_after_delete(): void
    {
        $user = User::factory()->create();
        $track = $this->makeTrack($user);
        $this->assertSame(1, $user->fresh()->tracks_count);

        $this->actingAs($user);
        (new DeleteTrack)->delete($track);

        $this->assertSame(0, $user->fresh()->tracks_count);
    }
}
