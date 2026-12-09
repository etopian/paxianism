<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Persona;
use App\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Service>
 */
class ServiceFactory extends Factory
{
    protected $model = Service::class;

    public function definition(): array
    {
        $title = fake()->randomElement([
            'Mixing & Mastering',
            'Session Guitar',
            'Cover Art Design',
            'Vocal Tuning',
            'Custom Beat Production',
        ]).' '.fake()->unique()->numberBetween(1000, 999999);

        return [
            'persona_id' => Persona::factory(),
            'slug' => Str::slug($title),
            'title' => $title,
            'summary' => fake()->sentence(12),
            'location' => fake()->city(),
            'body_html' => $this->bodyAsHtml(3),
            'is_public' => true,
        ];
    }

    /**
     * N paragraphs wrapped in `<p>` tags
     * -- the shape the Tiptap editor
     * produces.
     */
    private function bodyAsHtml(int $paragraphs): string
    {
        $parts = [];

        for ($i = 0; $i < $paragraphs; $i++) {
            $parts[] = (string) fake()->paragraph();
        }

        return '<p>'.implode('</p><p>', $parts).'</p>';
    }

    /**
     * A private draft: invisible to the
     * public, still open to its managers.
     */
    public function private(): self
    {
        return $this->state(fn (): array => [
            'is_public' => false,
        ]);
    }
}
