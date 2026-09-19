<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CoachSquadAssignment extends Model
{
    use HasFactory;
    use HasUuids;

    public const TYPE_HEAD = 'head';

    public const TYPE_ASSISTANT = 'assistant';

    protected $fillable = ['tenant_id', 'coach_profile_id', 'squad_id', 'assignment_type', 'starts_at', 'ends_at', 'is_active'];

    protected $casts = ['starts_at' => 'date', 'ends_at' => 'date', 'is_active' => 'boolean'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function coachProfile(): BelongsTo
    {
        return $this->belongsTo(CoachProfile::class);
    }

    public function squad(): BelongsTo
    {
        return $this->belongsTo(Squad::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->whereNull('ends_at');
    }
}
