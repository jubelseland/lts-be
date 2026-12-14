<?php

namespace App\Filament\Lts\Resources;

use App\Models\LtsUser;
use App\Models\PlatformUser;
use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

abstract class LtsResource extends Resource
{
    protected static ?string $viewPermission = null;

    protected static ?string $managePermission = null;

    protected static string | UnitEnum | null $navigationGroup = 'Pengguna & Akses';

    /** The signed-in operator whose actions this module records. */
    public static function operator(): LtsUser | PlatformUser | null
    {
        $user = auth('lts')->user();

        return $user instanceof LtsUser ? $user : null;
    }

    protected static function allows(string ...$permissions): bool
    {
        $user = auth('lts')->user();

        return $user instanceof LtsUser && $user->is_active && $user->hasAnyPermission(...$permissions);
    }

    public static function canAccess(): bool
    {
        return static::canViewAny();
    }

    public static function canViewAny(): bool
    {
        return static::allows(...array_filter([static::$viewPermission, static::$managePermission]));
    }

    public static function canView(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canCreate(): bool
    {
        return static::$managePermission !== null && static::allows(static::$managePermission);
    }

    public static function canEdit(Model $record): bool
    {
        return static::canCreate();
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::$shouldRegisterNavigation && static::canViewAny();
    }
}
