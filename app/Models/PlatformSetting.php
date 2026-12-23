<?php

namespace App\Models;

use App\Enums\DeploymentMode;
use App\Support\QueryMemo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlatformSetting extends Model
{
    protected $table = 'platform_settings';

    protected $fillable = ['deployment_mode', 'version', 'btn_provider_enabled', 'min_withdrawal_amount', 'reserve_amount', 'auto_withdrawal_enabled', 'auto_withdrawal_interval_days', 'auto_withdrawal_time', 'subscription_reminder_days', 'subscription_grace_days'];

    protected function casts(): array
    {
        return [
            'deployment_mode' => DeploymentMode::class,
            'version' => 'integer',
            'btn_provider_enabled' => 'boolean',
            'min_withdrawal_amount' => 'integer',
            'reserve_amount' => 'integer',
            'auto_withdrawal_enabled' => 'boolean',
            'auto_withdrawal_interval_days' => 'integer',
            'subscription_reminder_days' => 'integer',
            'subscription_grace_days' => 'integer',
        ];
    }

    /** The single settings row, read once per request. Lock and update it through a fresh query instead. */
    public static function current(): ?self
    {
        $settings = app(QueryMemo::class)->remember('platform_settings', 'current', fn (): ?self => self::query()->find(1));

        return $settings === null ? null : clone $settings;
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
