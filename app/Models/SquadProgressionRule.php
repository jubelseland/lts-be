<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SquadProgressionRule extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['tenant_id', 'from_squad_id', 'to_squad_id', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function fromSquad(): BelongsTo
    {
        return $this->belongsTo(Squad::class, 'from_squad_id');
    }

    public function toSquad(): BelongsTo
    {
        return $this->belongsTo(Squad::class, 'to_squad_id');
    }
}
