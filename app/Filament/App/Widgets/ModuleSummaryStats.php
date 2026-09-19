<?php

namespace App\Filament\App\Widgets;

use App\Models\User;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Filament\Widgets\Widget;

abstract class ModuleSummaryStats extends Widget
{
    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 'full';

    protected string $view = 'filament.app.widgets.module-summary-stats';

    /** @return array{cards: list<array{label: mixed, value: mixed, description: mixed, tone: string, icon: mixed}>} */
    protected function getViewData(): array
    {
        return [
            'cards' => array_map(
                fn (Stat $stat): array => [
                    'label' => $stat->getLabel(),
                    'value' => $stat->getValue(),
                    'description' => $stat->getDescription(),
                    'tone' => $this->resolveTone($stat->getColor()),
                    'icon' => $stat->getIcon(),
                ],
                $this->getStats(),
            ),
        ];
    }

    protected function tenantId(): ?string
    {
        $user = auth()->user();

        return $user instanceof User ? $user->tenant_id : null;
    }

    protected function countValue(int $value): string
    {
        return number_format($value, 0, ',', '.');
    }

    protected function percentValue(int $numerator, int $denominator): string
    {
        if ($denominator === 0) {
            return '-';
        }

        return number_format(($numerator / $denominator) * 100, 1, ',', '.') . '%';
    }

    protected function stat(
        string $label,
        string $value,
        string $description,
        Heroicon $icon,
        string $color,
    ): Stat {
        $stat = Stat::make($label, $value)
            ->description($description)
            ->icon($icon)
            ->color($color);

        return $stat;
    }

    /** @return array<int, Stat> */
    protected function getStats(): array
    {
        return [];
    }

    private function resolveTone(string | array | null $color): string
    {
        if (is_string($color) && in_array($color, ['primary', 'success', 'warning', 'danger', 'info', 'gray'], true)) {
            return $color;
        }

        return 'primary';
    }
}
