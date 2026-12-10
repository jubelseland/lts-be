<?php

namespace Database\Factories;

use App\Enums\CmsPublicationStatus;
use App\Models\NewsArticle;
use App\Models\NewsCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NewsArticle>
 */
class NewsArticleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'news_category_id' => NewsCategory::factory(),
            'title' => fake()->sentence(6),
            'slug' => fake()->unique()->slug(),
            'excerpt' => fake()->paragraph(),
            'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => fake()->paragraph()]]]]],
            'status' => CmsPublicationStatus::Draft,
            'published_at' => null,
            'hero_alt_text' => fake()->sentence(4),
            'seo_title' => null,
            'seo_description' => null,
        ];
    }
}
