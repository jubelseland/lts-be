<?php

namespace App\Models;

use App\Enums\DeploymentMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlatformSetting extends Model
{
    protected $table = 'platform_settings';

    protected $fillable = ['deployment_mode', 'version', 'btn_provider_enabled', 'min_withdrawal_amount', 'reserve_amount', 'subscription_reminder_days', 'subscription_grace_days'];

    protected function casts(): array
    {
        return [
            'deployment_mode' => DeploymentMode::class,
            'version' => 'integer',
            'btn_provider_enabled' => 'boolean',
            'min_withdrawal_amount' => 'integer',
            'reserve_amount' => 'integer',
            'subscription_reminder_days' => 'integer',
            'subscription_grace_days' => 'integer',
        ];
    }

    public function mode(): ?DeploymentMode
    {
        $mode = $this->getRawOriginal('deployment_mode');

        return is_string($mode) ? DeploymentMode::tryFrom($mode) : null;
    }

    /** @return HasMany<DeploymentModeChange, $this> */
    public function changes(): HasMany
    {
        return $this->hasMany(DeploymentModeChange::class, 'platform_setting_id');
    }
}
