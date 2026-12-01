<?php

namespace App\Filament\Lts\Resources\Cms;

use App\Filament\Lts\Resources\LtsResource;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

abstract class CmsResource extends LtsResource
{
    protected static string | UnitEnum | null $navigationGroup = 'CMS';

    public static function canDelete(Model $record): bool
    {
        return static::canCreate();
    }
}
