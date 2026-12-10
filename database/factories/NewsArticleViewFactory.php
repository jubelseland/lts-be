<?php

namespace Database\Factories;

use App\Models\NewsArticle;
use App\Models\NewsArticleView;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<NewsArticleView>
 */
class NewsArticleViewFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'news_article_id' => NewsArticle::factory(),
            'visitor_hash' => hash('sha256', (string) Str::uuid()),
            'viewed_at' => fake()->dateTimeBetween('-7 days', 'now'),
        ];
    }
}
