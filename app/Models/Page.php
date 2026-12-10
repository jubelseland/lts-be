<?php

namespace App\Models;

use App\Enums\CmsPublicationStatus;
use App\Models\Concerns\HasCmsPublication;
use App\Models\Concerns\ManagesRichEditorAttachments;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property array<string, mixed>|null $content
 * @property CmsPublicationStatus $status
 * @property CarbonInterface|null $published_at
 */
class Page extends Model
{
    use HasCmsPublication;

    /** @use HasFactory<\Database\Factories\PageFactory> */
    use HasFactory;

    use HasUuids;
    use ManagesRichEditorAttachments;

    protected $fillable = ['title', 'slug', 'excerpt', 'content', 'status', 'published_at', 'seo_title', 'seo_description'];

    protected function casts(): array
    {
        return ['content' => 'array', 'status' => CmsPublicationStatus::class, 'published_at' => 'immutable_datetime'];
    }

    /** @return list<string> */
    protected static function richEditorAttachmentAttributes(): array
    {
        return ['content'];
    }
}
