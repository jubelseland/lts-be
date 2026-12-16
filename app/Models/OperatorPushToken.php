<?php

namespace App\Models;

use Database\Factories\OperatorPushTokenFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class OperatorPushToken extends Model
{
    /** @use HasFactory<OperatorPushTokenFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = ['firebase_installation_id', 'is_active', 'last_used_at', 'last_sent_at', 'last_error_code'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'last_used_at' => 'datetime', 'last_sent_at' => 'datetime'];
    }

    /** @return MorphTo<Model, $this> */
    public function owner(): MorphTo
    {
        return $this->morphTo();
    }
}
