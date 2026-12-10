<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NewsArticleView extends Model
{
    /** @use HasFactory<\Database\Factories\NewsArticleViewFactory> */
    use HasFactory;

    protected $fillable = ['news_article_id', 'visitor_hash', 'viewed_at'];

    protected function casts(): array
    {
        return ['viewed_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<NewsArticle, $this> */
    public function article(): BelongsTo
    {
        return $this->belongsTo(NewsArticle::class, 'news_article_id');
    }
}
