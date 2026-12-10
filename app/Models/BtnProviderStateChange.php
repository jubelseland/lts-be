<?php

namespace App\Models;

use App\Enums\DeploymentMode;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class BtnProviderStateChange extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'actor_platform_user_id',
        'previous_state',
        'new_state',
        'deployment_mode',
        'readiness_snapshot',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'previous_state' => 'boolean',
            'new_state' => 'boolean',
            'deployment_mode' => DeploymentMode::class,
            'readiness_snapshot' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Audit status Provider BTN bersifat immutable.'));
        static::deleting(fn (): never => throw new LogicException('Audit status Provider BTN tidak dapat dihapus.'));
    }

    /** @return BelongsTo<PlatformUser, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(PlatformUser::class, 'actor_platform_user_id');
    }
}
