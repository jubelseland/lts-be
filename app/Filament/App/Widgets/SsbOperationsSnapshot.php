<?php

namespace App\Filament\App\Widgets;

use App\Filament\App\Resources\EmployeeLeaves\EmployeeLeaveResource;
use App\Filament\App\Resources\FinanceBills\FinanceBillResource;
use App\Filament\App\Resources\StudentLeaves\StudentLeaveResource;
use App\Filament\App\Resources\Students\StudentResource;
use App\Filament\App\Resources\TrainingSessions\TrainingSessionResource;
use App\Models\User;
use App\Queries\TenantDashboardQuery;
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

        $data['attentionUrls'] = [
            'registrations' => StudentResource::getUrl('index'),
            'student_leaves' => StudentLeaveResource::getUrl('index'),
            'employee_leaves' => EmployeeLeaveResource::getUrl('index'),
            'attendance' => TrainingSessionResource::getUrl('index'),
            'bills' => FinanceBillResource::getUrl('index'),
        ];
        $data['rangeOptions'] = [
            '7d' => '7 hari',
            'month' => 'Bulan ini',
            'period' => 'Periode akademik',
        ];

        return $data;
    }
}
