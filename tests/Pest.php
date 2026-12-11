<?php

use App\Enums\DeploymentMode;
use App\Models\PlatformSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class)->in('Feature');
uses(TestCase::class)->in('Integration');
uses(TestCase::class)->in('Unit');

function enableSubscriptionBilling(): void
{
    PlatformSetting::query()->whereKey(1)->update([
        'deployment_mode' => DeploymentMode::SaaSMultiTenant->value,
    ]);
}
