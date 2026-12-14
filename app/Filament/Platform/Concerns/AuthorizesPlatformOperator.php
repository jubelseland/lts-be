<?php

namespace App\Filament\Platform\Concerns;

use App\Models\PlatformUser;

/**
 * Lets an LTS module run in the platform panel: any active platform user may view and manage it.
 */
trait AuthorizesPlatformOperator
{
    public static function operator(): ?PlatformUser
    {
        $user = auth('platform')->user();

        return $user instanceof PlatformUser ? $user : null;
    }

    protected static function allows(string ...$permissions): bool
    {
        return static::operator()?->is_active === true;
    }
}
