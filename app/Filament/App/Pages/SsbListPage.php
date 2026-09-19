<?php

namespace App\Filament\App\Pages;

use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

abstract class SsbListPage extends Page
{
    public function getBreadcrumbs(): array
    {
        return [
            static::getUrl() => 'Data ' . static::getNavigationLabel(),
            'Daftar',
        ];
    }

    public function getBreadcrumb(): ?string
    {
        return 'Daftar';
    }

    public function getTitle(): string | Htmlable
    {
        return 'Daftar ' . static::getNavigationLabel();
    }
}
