<?php

namespace App\Filament\Lts\Resources\Cms\Widgets;

use Filament\Widgets\StatsOverviewWidget;

abstract class CmsSummaryStats extends StatsOverviewWidget
{
    protected int | string | array $columnSpan = 'full';

    protected int | array | null $columns = ['default' => 1, 'sm' => 2, 'xl' => 3];

    protected function formatCount(mixed $count): string
    {
        return number_format((int) $count, 0, ',', '.');
    }
}
