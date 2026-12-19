<?php

namespace App\Filament\Platform\Resources\FeaturedSsbs;

use App\Filament\Lts\Resources\Cms\FeaturedSsbs\FeaturedSsbResource as LtsFeaturedSsbResource;
use App\Filament\Platform\Concerns\AuthorizesPlatformOperator;
use App\Filament\Platform\Resources\FeaturedSsbs\Pages\ManageFeaturedSsbs;

class FeaturedSsbResource extends LtsFeaturedSsbResource
{
    use AuthorizesPlatformOperator;

    public static function getPages(): array
    {
        return [
            'index' => ManageFeaturedSsbs::route('/'),
        ];
    }
}
