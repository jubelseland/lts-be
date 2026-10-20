<?php

namespace App\Models;

use App\Enums\DeploymentMode;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class BtnCredentialOwnershipConfirmation extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'deployment_mode',
        'credential_fingerprint',
        'confirmed_by_platform_user_id',
        'confirmed_at',
    ];

    protected function casts(): array
    {
        return [
            'deployment_mode' => DeploymentMode::class,
            'confirmed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Konfirmasi kepemilikan credential BTN tidak dapat diubah.'));
        static::deleting(fn (): never => throw new LogicException('Konfirmasi kepemilikan credential BTN tidak dapat dihapus.'));
    }

    /** @return BelongsTo<PlatformUser, $this> */
    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(PlatformUser::class, 'confirmed_by_platform_user_id');
    }
}
