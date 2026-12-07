<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Models\Persona;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Scout\EngineManager;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The search against a REAL Typesense server.
 *
 * The rest of the suite runs on Scout's in-memory engine, so it never
 * needs a server. This test exercises the driver that runs in
 * production: it writes a document, reads it back and removes it
 * again.
 *
 * It is skipped when no Typesense server answers, and it uses its own
 * collection prefix (`paxianism_test_`) so it never touches the
 * development index.
 */
#[Group('RequiresTypesense')]
class RequiresTypesenseSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The real engine, in its own collection namespace.
        config([
            'scout.driver' => 'typesense',
            'scout.prefix' => 'paxianism_test_',
        ]);

        if (! $this->typesenseAnswers()) {
            $this->markTestSkipped('No Typesense server is reachable.');
        }
    }

    protected function tearDown(): void
    {
        // The test's own collections must not outlive the test.
        try {
            $engine = app(EngineManager::class)->engine();

            foreach ([new Track, new Persona] as $model) {
                $engine->deleteIndex($model->searchableAs());
            }
        } catch (\Throwable) {
            // Nothing to clean up.
        }

        parent::tearDown();
    }

    public function test_typesense_indexes_a_track_and_finds_it_again(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'title' => 'Zebra Crossing',
            'description' => 'A study in stripes and sound',
            'tags' => ['ambient'],
            'is_public' => true,
        ]);

        $track->searchable();

        $results = Track::search('Zebra')->take(10)->get();

        $this->assertTrue(
            $results->contains(fn (Track $found): bool => $found->id === $track->id),
            'The track was not found in the Typesense index.',
        );

        // The description is indexed too.
        $byDescription = Track::search('stripes')->take(10)->get();

        $this->assertTrue(
            $byDescription->contains(fn (Track $found): bool => $found->id === $track->id),
            'The track was not found by its description.',
        );
    }

    /**
     * Whether the Typesense server answers.
     */
    private function typesenseAnswers(): bool
    {
        $settings = config('scout.typesense.client-settings');

        try {
            $response = Http::withHeaders([
                'X-TYPESENSE-API-KEY' => (string) $settings['api_key'],
            ])->get(sprintf(
                'http://%s:%s/health',
                $settings['nodes'][0]['host'],
                $settings['nodes'][0]['port'],
            ));

            return $response->successful();
        } catch (\Throwable) {
            return false;
        }
    }
}
