<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Article;
use App\Models\ArticleRepost;
use App\Models\Persona;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ArticleRepost>
 */
class ArticleRepostFactory extends Factory
{
    protected $model = ArticleRepost::class;

    public function definition(): array
    {
        return [
            'persona_id' => Persona::factory(),
            'article_id' => Article::factory(),
            'created_at' => now(),
        ];
    }
}
