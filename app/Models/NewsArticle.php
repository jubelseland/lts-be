<?php

namespace App\Models;

use App\Enums\CmsPublicationStatus;
use App\Models\Concerns\HasCmsPublication;
use App\Models\Concerns\ManagesRichEditorAttachments;
use App\Support\CmsMediaPolicy;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * @property array<string, mixed>|null $content
 * @property CmsPublicationStatus $status
 * @property CarbonInterface|null $published_at
 */
class NewsArticle extends Model implements HasMedia
{
    use HasCmsPublication;

    /** @use HasFactory<\Database\Factories\NewsArticleFactory> */
    use HasFactory;

    use HasUuids;
    use InteractsWithMedia;
    use ManagesRichEditorAttachments;

    protected $fillable = [
        'news_category_id', 'author_id', 'author_display_name', 'author_role', 'title', 'slug', 'excerpt',
        'content', 'content_sections', 'stats', 'key_takeaways', 'tags', 'status', 'published_at',
        'hero_alt_text', 'hero_caption', 'seo_title', 'seo_description',
    ];

    protected function casts(): array
    {
        return [
            'content' => 'array',
            'content_sections' => 'array',
            'stats' => 'array',
            'key_takeaways' => 'array',
            'tags' => 'array',
            'status' => CmsPublicationStatus::class,
            'published_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<NewsCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(NewsCategory::class, 'news_category_id');
    }

    /** @return BelongsTo<NewsCategory, $this> */
    public function newsCategory(): BelongsTo
    {
        return $this->category();
    }

    /** @return BelongsTo<LtsUser, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(LtsUser::class, 'author_id');
    }

    /** @return HasMany<NewsArticleView, $this> */
    public function views(): HasMany
    {
        return $this->hasMany(NewsArticleView::class, 'news_article_id');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('hero')->useDisk(CmsMediaPolicy::STORAGE_DISK)->singleFile();
        $this->addMediaCollection('author-avatar')->useDisk(CmsMediaPolicy::STORAGE_DISK)->singleFile();
    }

    public function registerMediaConversions(?Media $media = null): void {}

    /** @return list<string> */
    protected static function richEditorAttachmentAttributes(): array
    {
        return ['content', 'content_sections'];
    }
}
