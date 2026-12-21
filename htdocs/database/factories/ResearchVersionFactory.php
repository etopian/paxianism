<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ResearchManuscript;
use App\Models\ResearchVersion;
use App\Models\User;
use App\Support\MarkdownRenderer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResearchVersion>
 */
class ResearchVersionFactory extends Factory
{
    /**
     * The model the factory builds.
     */
    protected $model = ResearchVersion::class;

    /**
     * The default state of a version.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $manuscript = ResearchManuscript::factory();

        $body = fake()->text(600);

        return [
            'research_manuscript_id' => $manuscript,
            'version' => 1,
            'title' => fake()->sentence(5),
            'abstract' => fake()->paragraph(2),
            'body_markdown' => $body,
            'body_html' => app(MarkdownRenderer::class)->render($body),
            'change_note' => null,
            'user_id' => User::factory(),
        ];
    }
}
