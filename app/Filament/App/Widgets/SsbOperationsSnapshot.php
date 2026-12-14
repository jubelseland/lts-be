<?php

namespace App\Filament\App\Widgets;

use App\Filament\App\Resources\EmployeeLeaves\EmployeeLeaveResource;
use App\Filament\App\Resources\FinanceBills\FinanceBillResource;
use App\Filament\App\Resources\StudentLeaves\StudentLeaveResource;
use App\Filament\App\Resources\Students\StudentResource;
use App\Filament\App\Resources\TrainingSessions\TrainingSessionResource;
use App\Models\User;
use App\Queries\TenantDashboardQuery;
use App\Services\SubscriptionAccess;
use App\Support\SubscriptionFeatureMap;
use Filament\Widgets\Widget;

class SsbOperationsSnapshot extends Widget
{
    public string $range = 'month';

    protected static bool $isLazy = false;

    protected static ?int $sort = -4;

    protected int | string | array $columnSpan = 'full';

    protected string $view = 'filament.app.widgets.ssb-operations-snapshot';

    public function setRange(string $range): void
    {
        if (in_array($range, ['7d', 'month', 'period'], true)) {
            $this->range = $range;
        }
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $user = auth()->user();
        $data = $user instanceof User
            ? app(TenantDashboardQuery::class)->for($user, $this->range)
            : app(TenantDashboardQuery::class)->for(new User, $this->range);

        $screens = [
            'registrations' => StudentResource::class,
            'student_leaves' => StudentLeaveResource::class,
            'employee_leaves' => EmployeeLeaveResource::class,
            'attendance' => TrainingSessionResource::class,
            'bills' => FinanceBillResource::class,
        ];
        $tenant = $user instanceof User ? $user->tenant : null;
        $data['attention'] = array_values(array_filter(
            $data['attention'],
            fn (array $item): bool => $tenant === null
                || app(SubscriptionAccess::class)->allows($tenant, SubscriptionFeatureMap::CLASSES[$screens[$item['type']]]),
        ));
        $data['attentionUrls'] = array_map(fn (string $screen): string => $screen::getUrl('index'), $screens);
        $data['rangeOptions'] = [
            '7d' => '7 hari',
            'month' => 'Bulan ini',
            'period' => 'Periode akademik',
        ];

        return $data;
    }
}
