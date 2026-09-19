<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PromotionRun extends Model
{
    use HasFactory;
    use HasUuids;

    public $timestamps = false;

    protected $fillable = ['tenant_id', 'effective_date', 'idempotency_key', 'executed_by', 'executed_at', 'promoted_count', 'summary', 'created_at'];

    protected $casts = ['effective_date' => 'date', 'executed_at' => 'datetime', 'promoted_count' => 'integer', 'summary' => 'array', 'created_at' => 'datetime'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function executedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'executed_by');
    }
}
