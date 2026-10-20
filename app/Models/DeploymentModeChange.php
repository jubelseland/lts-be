<?php

namespace App\Models;

use App\Enums\BtnCredentialOwnerType;
use App\Enums\DeploymentMode;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class DeploymentModeChange extends Model
{
    use HasUuids;

    protected $fillable = [
        'platform_setting_id',
        'actor_platform_user_id',
        'previous_mode',
        'new_mode',
        'credential_owner_type',
        'credential_owner_tenant_id',
        'credential_owner_key',
        'resulting_version',
        'preflight_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'previous_mode' => DeploymentMode::class,
            'new_mode' => DeploymentMode::class,
            'credential_owner_type' => BtnCredentialOwnerType::class,
            'resulting_version' => 'integer',
            'preflight_snapshot' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Audit mode deployment tidak dapat diubah.'));
        static::deleting(fn (): never => throw new LogicException('Audit mode deployment tidak dapat dihapus.'));
    }

    /** @return BelongsTo<PlatformSetting, $this> */
    public function platformSetting(): BelongsTo
    {
        return $this->belongsTo(PlatformSetting::class);
    }

    /** @return BelongsTo<PlatformUser, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(PlatformUser::class, 'actor_platform_user_id');
    }
}
