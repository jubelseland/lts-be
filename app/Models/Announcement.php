<?php

namespace App\Models;

use App\Models\Concerns\HasTranslatedAttributes;
use App\Models\Concerns\ManagesRichEditorAttachments;
use App\Support\ImageStorage;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Announcement extends Model
{
    use HasFactory;
    use HasTranslatedAttributes;
    use HasUuids;
    use ManagesRichEditorAttachments;

    protected $fillable = ['tenant_id', 'created_by', 'title', 'title_id', 'content', 'content_id', 'attachment_path', 'status', 'published_at', 'expires_at'];

    protected $casts = ['title' => 'array', 'content' => 'array', 'published_at' => 'datetime', 'expires_at' => 'datetime'];

    protected ?string $oldAttachmentPathPendingDeletion = null;

    protected static function booted(): void
    {
        static::updating(function (Announcement $announcement): void {
            if ($announcement->isDirty('attachment_path')) {
                $announcement->oldAttachmentPathPendingDeletion = $announcement->getRawOriginal('attachment_path');
            }
        });

        static::updated(function (Announcement $announcement): void {
            ImageStorage::delete($announcement->oldAttachmentPathPendingDeletion, 'announcements/attachments');
        });

        static::deleted(function (Announcement $announcement): void {
            ImageStorage::delete($announcement->getRawOriginal('attachment_path'), 'announcements/attachments');
            Notification::query()
                ->where('tenant_id', $announcement->tenant_id)
                ->where('source_type', self::class)
                ->where('source_id', $announcement->getKey())
                ->delete();
        });
    }

    /** @return list<string> */
    protected static function richEditorAttachmentAttributes(): array
    {
        return ['content'];
    }

    /** @param string|array{id?: string|null, en?: string|null}|null $value */
    public function setTitleAttribute(string | array | null $value): void
    {
        $this->setTranslatedAttribute('title', $value);
    }

    /** @param string|array{id?: string|null, en?: string|null}|null $value */
    public function setContentAttribute(string | array | null $value): void
    {
        $this->setTranslatedAttribute('content', $value);
    }

    public function getTitleIdAttribute(): ?string
    {
        return $this->translated('title');
    }

    public function setTitleIdAttribute(?string $value): void
    {
        $this->setTranslatedAttribute('title', $value);
    }

    public function getContentIdAttribute(): ?string
    {
        return $this->translated('content');
    }

    public function setContentIdAttribute(?string $value): void
    {
        $this->setTranslatedAttribute('content', $value);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function targets(): HasMany
    {
        return $this->hasMany(AnnouncementTarget::class);
    }
}
