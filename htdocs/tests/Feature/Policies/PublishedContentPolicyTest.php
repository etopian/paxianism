<?php

declare(strict_types=1);

namespace Tests\Feature\Policies;

use App\Models\Article;
use App\Models\Event;
use App\Models\Playlist;
use App\Models\User;
use Tests\Support\PersonaTest;

/**
 * The four scenarios of the three "published on a persona" policies:
 * `PlaylistPolicy`, `ArticlePolicy` and `EventPolicy`.
 *
 * They share the same shape: the record belongs to a PERSONA, so the
 * ownership question is asked about the persona's team.
 */
class PublishedContentPolicyTest extends PolicyTestCase
{
    public function test_a_manager_may_edit_the_playlist_the_article_and_the_event(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $playlist = Playlist::factory()->for($persona)->create();
        $article = Article::factory()->for($persona)->create();
        $event = Event::factory()->for($persona)->create();

        $this->assertAllows($owner, 'update', $playlist);
        $this->assertAllows($owner, 'delete', $playlist);
        $this->assertAllows($owner, 'addTrack', $playlist);

        $this->assertAllows($owner, 'update', $article);
        $this->assertAllows($owner, 'delete', $article);

        $this->assertAllows($owner, 'update', $event);
        $this->assertAllows($owner, 'delete', $event);
    }

    public function test_a_stranger_may_not_edit_them(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $playlist = Playlist::factory()->for($persona)->create();
        $article = Article::factory()->for($persona)->create();
        $event = Event::factory()->for($persona)->create();

        $stranger = $this->userWithoutPermissions();

        $this->assertDenies($stranger, 'update', $playlist);
        $this->assertDenies($stranger, 'update', $article);
        $this->assertDenies($stranger, 'update', $event);
    }

    public function test_a_private_playlist_article_or_event_is_hidden_from_the_public(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $playlist = Playlist::factory()->for($persona)->create(['is_public' => false]);
        $article = Article::factory()->for($persona)->create(['is_public' => false]);
        $event = Event::factory()->for($persona)->create(['is_public' => false]);

        $stranger = $this->userWithoutPermissions();

        $this->assertDenies($stranger, 'view', $playlist);
        $this->assertDenies($stranger, 'view', $article);
        $this->assertDenies($stranger, 'view', $event);

        // The manager keeps access.
        $this->assertAllows($owner, 'view', $playlist);
        $this->assertAllows($owner, 'view', $article);
        $this->assertAllows($owner, 'view', $event);
    }

    public function test_a_public_playlist_article_or_event_is_visible_to_everybody(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $playlist = Playlist::factory()->for($persona)->create(['is_public' => true]);
        $article = Article::factory()->for($persona)->create(['is_public' => true]);
        $event = Event::factory()->for($persona)->create(['is_public' => true]);

        $stranger = $this->userWithoutPermissions();

        $this->assertAllows($stranger, 'view', $playlist);
        $this->assertAllows($stranger, 'view', $article);
        $this->assertAllows($stranger, 'view', $event);
    }

    public function test_a_private_article_cannot_be_reposted(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $private = Article::factory()->for($persona)->create(['is_public' => false]);
        $public = Article::factory()->for($persona)->create(['is_public' => true]);

        $stranger = $this->userWithoutPermissions();

        $this->assertDenies($stranger, 'repost', $private);
        $this->assertAllows($stranger, 'repost', $public);
    }

    public function test_the_article_of_a_blocked_persona_is_hidden_and_cannot_be_reposted(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $article = Article::factory()->for($persona)->create(['is_public' => true]);

        $persona->forceFill(['blocked_at' => now()])->save();
        $article->refresh();

        $stranger = $this->userWithoutPermissions();

        $this->assertDenies($stranger, 'view', $article);
        $this->assertDenies($stranger, 'repost', $article);
    }
}
