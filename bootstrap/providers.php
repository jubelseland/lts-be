<?php

use App\Providers\AppServiceProvider;
use App\Providers\Filament\AppPanelProvider;
use App\Providers\Filament\LtsPanelProvider;
use App\Providers\Filament\PlatformPanelProvider;
use App\Providers\RepositoryServiceProvider;

return [
    AppServiceProvider::class,
    AppPanelProvider::class,
    PlatformPanelProvider::class,
    LtsPanelProvider::class,
    RepositoryServiceProvider::class,
];
