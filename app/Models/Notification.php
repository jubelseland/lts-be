<?php

namespace App\Models;

use App\Models\Concerns\HasTranslatedAttributes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Notification extends Model
{
    public const STATUS_READ = 'read';

    public const STATUS_UNREAD = 'unread';

    use HasFactory;
    use HasTranslatedAttributes;
    use HasUuids;

    public $timestamps = false;

    protected $fillable = ['tenant_id', 'user_id', 'type', 'title', 'title_id', 'message', 'message_id', 'data', 'source_type', 'source_id', 'read_at', 'created_at'];

    protected $casts = ['title' => 'array', 'message' => 'array', 'data' => 'array', 'read_at' => 'datetime', 'created_at' => 'datetime'];

    protected $appends = ['status'];

    /** @param string|array{id?: string|null, en?: string|null}|null $value */
    public function setTitleAttribute(string | array | null $value): void
    {
        $this->setTranslatedAttribute('title', $value);
    }

    /** @param string|array{id?: string|null, en?: string|null}|null $value */
    public function setMessageAttribute(string | array | null $value): void
    {
        $this->setTranslatedAttribute('message', $value);
    }

    public function getTitleIdAttribute(): ?string
    {
        return $this->translated('title');
    }

    public function setTitleIdAttribute(?string $value): void
    {
        $this->setTranslatedAttribute('title', $value);
    }

    public function getMessageIdAttribute(): ?string
    {
        return $this->translated('message');
    }

    public function setMessageIdAttribute(?string $value): void
    {
        $this->setTranslatedAttribute('message', $value);
    }

    public function scopeUnread(Builder $query): Builder
    {
        return $query->whereNull('read_at');
    }

    public function unread(): bool
    {
        return $this->read_at === null;
    }

    /**
     * A push delayed by a queue backlog or an outage is noise, so it is only sent while the notification is recent and unread.
     */
    public function isDeliverableByPush(): bool
    {
        return ! $this->isPushSuppressed()
            && $this->unread()
            && $this->created_at->gte(now()->subMinutes((int) config('services.firebase.push_max_age_minutes')));
    }

    /**
     * Routine system housekeeping stays in the bell and history, but never wakes a device.
     */
    public function isPushSuppressed(): bool
    {
        return is_array($this->data) && ($this->data['push'] ?? true) === false;
    }

    public function getStatusAttribute(): string
    {
        return $this->unread() ? self::STATUS_UNREAD : self::STATUS_READ;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
