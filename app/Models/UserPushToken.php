<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserPushToken extends Model
{
    public const CLIENT_FILAMENT = 'filament';

    public const CLIENT_PWA = 'pwa';

    use HasFactory;
    use HasUuids;

    protected $fillable = ['tenant_id', 'user_id', 'token', 'firebase_installation_id', 'platform', 'client_type', 'is_active', 'last_used_at', 'last_sent_at', 'last_error_code'];

    protected $casts = ['is_active' => 'boolean', 'last_used_at' => 'datetime', 'last_sent_at' => 'datetime'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
