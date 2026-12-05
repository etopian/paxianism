<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Livewire\Actions\ManagePlaylistTracks;
use App\Models\Comment;
use App\Models\Follow;
use App\Models\Like;
use App\Models\Listen;
use App\Models\Persona;
use App\Models\Playlist;
use App\Models\Repost;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * Coverage for `php artisan counters:recalculate`.
 *
 * The command exists because the MVP maintains eight denormalised
 * counter columns (playlists.tracks_count, tracks.likes_count,
 * tracks.reposts_count, tracks.comments_count, tracks.plays_count,
 * personas.tracks_count, personas.followers_count, personas.following_count)
 * and several realistic edge cases can leave the column out of
 * sync with the source data. Most notably, the `playlist_track`
 * pivot's `track_id` FK has `cascadeOnDelete()` -- deleting a
 * track auto-removes its pivot rows but never decrements the
 * playlist's count, so the header drifts.
 *
 * The test fixtures deliberately bypass the action layer /
 * model listeners (raw DB::table updates, direct deletes) so
 * the test mirrors a real-world drift rather than the happy
 * path. The assertions then verify the command rewrites the
 * cached column to match the source data.
 */
class RecalculateCountersTest extends TestCase
{
    use RefreshDatabase;

    public function test_healthy_counters_are_left_untouched(): void
    {
        // Sanity: with no data and no drift, every spec reports
        // "0 mismatches" and the DB has no rows to update. This
        // is the no-op case that operators rely on when they're
        // not sure whether recalculation is needed.
        $exitCode = Artisan::call('counters:recalculate');
        $output = Artisan::output();

        $this->assertSame(0, $exitCode, 'counters:recalculate should exit 0 on success. Output: '.$output);
        $this->assertStringContainsString('Done. Checked 0 owner row(s) across 8 spec(s); 0 mismatched, 0 updated.', $output);
    }

    public function test_playlist_track_count_drift_is_corrected(): void
    {
        // Setup: a playlist with two tracks added through the
        // action layer (so the count is correct at 2). Then we
        // simulate drift by writing directly to the column --
        // e.g. an earlier version of the action that rolled
        // back the decrement while keeping the detach, or a
        // data import that overwrote the column.
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($user))->create();
        $trackA = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $trackB = Track::factory()->for(PersonaTest::personaOf($user))->create();

        (new ManagePlaylistTracks)->add($playlist, $trackA);
        (new ManagePlaylistTracks)->add($playlist, $trackB);

        $this->assertSame(2, $playlist->fresh()->tracks_count);

        DB::table('playlists')
            ->where('id', $playlist->id)
            ->update(['tracks_count' => 99]);

        $exitCode = Artisan::call('counters:recalculate', ['--only' => 'playlists.tracks']);
        $output = Artisan::output();

        $this->assertSame(0, $exitCode, 'command should exit 0. Output: '.$output);
        $this->assertStringContainsString('99', $output, 'old value 99 should appear in the report table');
        $this->assertStringContainsString('2', $output, 'corrected value 2 should appear in the report table');

        $this->assertSame(2, $playlist->fresh()->tracks_count);
    }

    public function test_playlist_track_count_after_cascade_delete_is_corrected(): void
    {
        // The realistic bug: a track is deleted (owner action
        // goes through Track::boot, which decrements the
        // owner's tracks_count). The DB-level cascade on
        // playlist_track.track_id silently removes the pivot
        // row, but ManagePlaylistTracks::remove() is never
        // called, so the playlist's tracks_count is stale.
        //
        // Before the command, the playlist header would still
        // say "2 tracks" but the list would render one row.
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($user))->create();
        $trackA = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $trackB = Track::factory()->for(PersonaTest::personaOf($user))->create();

        (new ManagePlaylistTracks)->add($playlist, $trackA);
        (new ManagePlaylistTracks)->add($playlist, $trackB);
        $this->assertSame(2, $playlist->fresh()->tracks_count);

        $trackA->delete();

        // Cascade has fired: the pivot row is gone but the
        // cached count still says 2.
        $this->assertCount(1, DB::table('playlist_track')->where('playlist_id', $playlist->id)->get());
        $this->assertSame(2, $playlist->fresh()->tracks_count);

        $this->artisan('counters:recalculate', ['--only' => 'playlists.tracks'])
            ->assertSuccessful();

        $this->assertSame(1, $playlist->fresh()->tracks_count);
    }

    public function test_track_likes_count_drift_is_corrected(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $likerA = User::factory()->create();
        $likerB = User::factory()->create();

        Like::factory()->for(PersonaTest::personaOf($likerA))->for($track)->create();
        Like::factory()->for(PersonaTest::personaOf($likerB))->for($track)->create();
        $this->assertSame(2, $track->fresh()->likes_count);

        DB::table('tracks')
            ->where('id', $track->id)
            ->update(['likes_count' => 0]);

        $this->artisan('counters:recalculate', ['--only' => 'tracks.likes'])
            ->assertSuccessful();

        $this->assertSame(2, $track->fresh()->likes_count);
    }

    public function test_track_reposts_count_drift_is_corrected(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $reposterA = User::factory()->create();
        $reposterB = User::factory()->create();

        Repost::factory()->for(PersonaTest::personaOf($reposterA))->for($track)->create();
        Repost::factory()->for(PersonaTest::personaOf($reposterB))->for($track)->create();
        $this->assertSame(2, $track->fresh()->reposts_count);

        DB::table('tracks')->where('id', $track->id)->update(['reposts_count' => 7]);

        $this->artisan('counters:recalculate', ['--only' => 'tracks.reposts'])
            ->assertSuccessful();

        $this->assertSame(2, $track->fresh()->reposts_count);
    }

    public function test_track_comments_count_drift_is_corrected(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $commenter = User::factory()->create();

        Comment::factory()->for(PersonaTest::personaOf($commenter))->for($track)->create();
        Comment::factory()->for(PersonaTest::personaOf($commenter))->for($track)->create();
        Comment::factory()->for(PersonaTest::personaOf($commenter))->for($track)->create();
        $this->assertSame(3, $track->fresh()->comments_count);

        DB::table('tracks')->where('id', $track->id)->update(['comments_count' => 0]);

        $this->artisan('counters:recalculate', ['--only' => 'tracks.comments'])
            ->assertSuccessful();

        $this->assertSame(3, $track->fresh()->comments_count);
    }

    public function test_track_plays_count_drift_is_corrected(): void
    {
        // `plays_count` (cached column) is fed by the `listens`
        // table via the `listens()` relation. The spec is the
        // one with the naming asymmetry, and this test pins
        // both ends: the source list rows and the cached
        // column.
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();

        Listen::factory()->for($track)->for($user)->count(4)->create();
        $this->assertSame(4, $track->fresh()->plays_count);

        DB::table('tracks')->where('id', $track->id)->update(['plays_count' => 0]);

        $this->artisan('counters:recalculate', ['--only' => 'tracks.plays'])
            ->assertSuccessful();

        $this->assertSame(4, $track->fresh()->plays_count);
    }

    public function test_user_tracks_count_drift_is_corrected(): void
    {
        $user = User::factory()->create();
        $persona = PersonaTest::personaOf($user);
        Track::factory()->for($persona)->count(3)->create();
        $this->assertSame(3, $persona->fresh()->tracks_count);

        DB::table('personas')->where('id', $persona->id)->update(['tracks_count' => 0]);

        $this->artisan('counters:recalculate', ['--only' => 'personas.tracks'])
            ->assertSuccessful();

        $this->assertSame(3, $persona->fresh()->tracks_count);
    }

    public function test_user_followers_count_drift_is_corrected(): void
    {
        $user = User::factory()->create();
        $followerA = User::factory()->create();
        $followerB = User::factory()->create();

        $persona = PersonaTest::personaOf($user);
        Follow::factory()->for(PersonaTest::personaOf($followerA), 'follower')->for($persona, 'followed')->create();
        Follow::factory()->for(PersonaTest::personaOf($followerB), 'follower')->for($persona, 'followed')->create();
        $this->assertSame(2, $persona->fresh()->followers_count);

        DB::table('personas')->where('id', $persona->id)->update(['followers_count' => 0]);

        $this->artisan('counters:recalculate', ['--only' => 'personas.followers'])
            ->assertSuccessful();

        $this->assertSame(2, $persona->fresh()->followers_count);
    }

    public function test_user_following_count_drift_is_corrected(): void
    {
        $user = User::factory()->create();
        $followedA = User::factory()->create();
        $followedB = User::factory()->create();

        $persona = PersonaTest::personaOf($user);
        Follow::factory()->for($persona, 'follower')->for(PersonaTest::personaOf($followedA), 'followed')->create();
        Follow::factory()->for($persona, 'follower')->for(PersonaTest::personaOf($followedB), 'followed')->create();
        $this->assertSame(2, $persona->fresh()->following_count);

        DB::table('personas')->where('id', $persona->id)->update(['following_count' => 0]);

        $this->artisan('counters:recalculate', ['--only' => 'personas.following'])
            ->assertSuccessful();

        $this->assertSame(2, $persona->fresh()->following_count);
    }

    public function test_dry_run_does_not_write(): void
    {
        // --dry-run must walk the data, report mismatches, and
        // exit cleanly -- WITHOUT issuing any UPDATE. The
        // operator uses this to preview the damage before
        // committing to a write.
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($user))->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();
        (new ManagePlaylistTracks)->add($playlist, $track);
        DB::table('playlists')->where('id', $playlist->id)->update(['tracks_count' => 42]);

        $exitCode = Artisan::call('counters:recalculate', [
            '--only' => 'playlists.tracks',
            '--dry-run' => true,
        ]);
        $output = Artisan::output();

        $this->assertSame(0, $exitCode, 'dry-run should exit 0. Output: '.$output);
        $this->assertStringContainsString('[DRY RUN]', $output);
        $this->assertStringContainsString('42', $output, 'drift value 42 should appear in the report');
        $this->assertStringContainsString('would be updated', $output);

        // The cached column is still 42 -- the dry-run did
        // not touch it.
        $this->assertSame(42, $playlist->fresh()->tracks_count);

        // A second non-dry-run on the same data fixes it.
        Artisan::call('counters:recalculate', ['--only' => 'playlists.tracks']);
        $this->assertSame(1, $playlist->fresh()->tracks_count);
    }

    public function test_only_filter_does_not_touch_other_counters(): void
    {
        // Recalculating the playlist counter must not touch the
        // track's likes count (or any other counter) even when
        // the latter is drifted. --only= is a precise filter,
        // not a hint.
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $liker = User::factory()->create();
        Like::factory()->for(PersonaTest::personaOf($liker))->for($track)->create();
        DB::table('tracks')->where('id', $track->id)->update(['likes_count' => 99]);

        $this->artisan('counters:recalculate', ['--only' => 'playlists.tracks'])
            ->assertSuccessful();

        $this->assertSame(99, $track->fresh()->likes_count);
    }

    public function test_invalid_only_key_fails_with_a_helpful_message(): void
    {
        // Unknown keys are a programming error, not a runtime
        // one. The command exits with a failure code and a
        // message that lists the valid keys, so an operator
        // (or a CI step) can recover without digging through
        // source.
        $exitCode = Artisan::call('counters:recalculate', ['--only' => 'no.such.counter']);
        $output = Artisan::output();

        $this->assertSame(1, $exitCode, 'invalid key should exit 1');
        $this->assertStringContainsString('Error:', $output, 'error message should be prefixed with "Error:" for visibility in a real terminal');
        $this->assertStringContainsString('no.such.counter', $output);
        $this->assertStringContainsString('playlists.tracks', $output);
        $this->assertStringContainsString('Valid keys', $output);
    }

    public function test_only_accepts_multiple_comma_separated_keys(): void
    {
        // Sanity check for the parser: a comma-separated list
        // is interpreted as a union of specs, run in order.
        $user = User::factory()->create();
        $persona = PersonaTest::personaOf($user);
        Track::factory()->for($persona)->count(2)->create();
        DB::table('personas')->where('id', $persona->id)->update(['tracks_count' => 0]);

        $exitCode = Artisan::call('counters:recalculate', ['--only' => 'playlists.tracks,personas.tracks']);
        $output = Artisan::output();

        $this->assertSame(0, $exitCode, 'command should exit 0. Output: '.$output);
        // The summary mentions both specs were processed.
        $this->assertStringContainsString('2 spec(s)', $output);

        $this->assertSame(2, $persona->fresh()->tracks_count);
    }

    public function test_command_processes_all_specs_when_only_is_omitted(): void
    {
        // With --only omitted, the command iterates all 8
        // specs. We seed drift on two of them and confirm the
        // command fixes both in a single run, with the summary
        // line acknowledging the total.
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();
        Like::factory()->for(Persona::factory())->for($track)->create();
        Like::factory()->for(Persona::factory())->for($track)->create();
        DB::table('tracks')->where('id', $track->id)->update(['likes_count' => 0]);
        DB::table('personas')->where('id', PersonaTest::personaOf($user)->id)->update(['tracks_count' => 0]);

        $exitCode = Artisan::call('counters:recalculate');
        $output = Artisan::output();

        $this->assertSame(0, $exitCode, 'counters:recalculate should exit 0 on success. Output: '.$output);
        $this->assertStringContainsString('8 spec(s)', $output);
        $this->assertStringContainsString('2 mismatched', $output);
        $this->assertStringContainsString('2 updated', $output);

        $this->assertSame(2, $track->fresh()->likes_count);
        $this->assertSame(1, PersonaTest::personaOf($user)->fresh()->tracks_count);
    }

    public function test_command_never_deletes_rows_or_files(): void
    {
        // The UploadAuditTest guard forbids new
        // Storage::delete / unlink / etc. in app/. This test
        // is a sibling pin: the recalculate command is a
        // read-mostly maintenance tool. It only UPDATEs the
        // counter columns. Confirm by walking the source
        // class for the dangerous symbols and asserting none
        // are present. (The grep is in the test, not in
        // app/ code, so it's not itself a violating call.)
        //
        // We strip PHP line comments (// ...) and block
        // comments (/* ... */) before the grep, because the
        // class docblock deliberately lists the forbidden
        // call names as a warning to future maintainers --
        // those mentions would trip a naive literal grep.
        $source = file_get_contents(
            base_path('app/Console/Commands/RecalculateCounters.php'),
        );
        $this->assertNotFalse($source);

        $stripped = preg_replace([
            '#//[^\n]*#',                 // line comments
            '#/\*.*?\*/#s',               // block comments
            '#^\s*\*[^\n]*#m',            // continuation lines in docblocks
        ], '', $source);

        foreach ([
            'Storage::delete',
            'Storage::disk',
            'File::delete',
            'unlink(',
            'rmdir(',
        ] as $needle) {
            $this->assertStringNotContainsString(
                $needle,
                $stripped,
                "RecalculateCounters must not call {$needle} -- the command is a read-mostly recalculation tool, not a file/row purge.",
            );
        }

        // And the only SQL it issues is UPDATEs (no DELETE
        // statement, no TRUNCATE).
        $this->assertStringNotContainsString('->delete()', $stripped);
        $this->assertStringNotContainsString('truncate', $stripped);
    }
}
