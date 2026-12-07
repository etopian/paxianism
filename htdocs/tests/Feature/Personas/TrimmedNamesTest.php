<?php

declare(strict_types=1);

namespace Tests\Feature\Personas;

use App\Models\Persona;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The free text never carries surrounding whitespace.
 *
 * A trailing space is invisible in a form but visible in a page
 * title ("Ali  | Paxianism"), in the meta description and in the
 * search results.
 */
class TrimmedNamesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_persona_name_is_trimmed_when_it_is_saved(): void
    {
        $owner = User::factory()->create(['name' => 'Alene Strosin']);

        $persona = PersonaTest::personaOf($owner);

        $persona->forceFill(['name' => '  Ali Hassan  '])->save();

        $this->assertSame('Ali Hassan', $persona->fresh()->name);
    }

    public function test_a_persona_bio_and_location_are_trimmed(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $persona->forceFill([
            'bio' => "new persona \n",
            'location' => '  Cairo  ',
        ])->save();

        $fresh = $persona->fresh();

        $this->assertSame('new persona', $fresh->bio);
        $this->assertSame('Cairo', $fresh->location);
    }

    public function test_an_account_name_is_trimmed_when_it_is_saved(): void
    {
        $user = User::factory()->create(['name' => '  Alene Strosin  ']);

        $this->assertSame('Alene Strosin', $user->fresh()->name);
    }

    public function test_a_track_title_description_and_lyrics_are_trimmed(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $track = Track::factory()->for($persona)->create([
            'title' => '  Midnight Drive  ',
            'description' => '  A slow drive.  ',
            'lyrics' => "  Neon on the boulevard \n",
        ]);

        $fresh = $track->fresh();

        $this->assertSame('Midnight Drive', $fresh->title);
        $this->assertSame('A slow drive.', $fresh->description);
        $this->assertSame('Neon on the boulevard', $fresh->lyrics);
    }

    public function test_the_page_title_of_a_persona_has_no_double_space(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        // A persona that was written before the trim existed.
        $persona->forceFill(['name' => 'Ali Hassan '])->save();

        $html = $this->get(route('persona.show', ['persona' => $persona->slug]))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression(
            '/<title>\s*Ali Hassan \| Paxianism\s*<\/title>/',
            $html
        );

        $this->assertStringNotContainsString('Ali Hassan  |', $html);
    }
}
