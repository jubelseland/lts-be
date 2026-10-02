<?php

namespace App\Filament\App\Widgets;

use App\Filament\App\Resources\CalendarEvents\CalendarEventResource;
use App\Filament\App\Resources\EmployeeLeaves\EmployeeLeaveResource;
use App\Filament\App\Resources\FinanceBills\FinanceBillResource;
use App\Filament\App\Resources\FinancePayments\FinancePaymentResource;
use App\Filament\App\Resources\Schedules\ScheduleResource;
use App\Filament\App\Resources\StudentLeaves\StudentLeaveResource;
use App\Filament\App\Resources\Students\StudentResource;
use App\Filament\App\Resources\TrainingSessions\TrainingSessionResource;
use App\Models\User;
use App\Queries\TenantDashboardQuery;
use Filament\Support\Icons\Heroicon;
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

        $data['shortcuts'] = $this->shortcuts();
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

    /** @return list<array{label: string, description: string, url: string, icon: Heroicon}> */
    private function shortcuts(): array
    {
        return [
            [
                'label' => 'Siswa',
                'description' => 'Kelola data peserta',
                'url' => StudentResource::getUrl(StudentResource::canCreate() ? 'create' : 'index'),
                'icon' => Heroicon::OutlinedUserGroup,
            ],
            [
                'label' => 'Jadwal latihan',
                'description' => 'Atur agenda tim',
                'url' => ScheduleResource::getUrl('index'),
                'icon' => Heroicon::OutlinedCalendarDays,
            ],
            [
                'label' => 'Sesi latihan',
                'description' => 'Kelola sesi dan absensi',
                'url' => TrainingSessionResource::getUrl('index'),
                'icon' => Heroicon::OutlinedClipboardDocumentCheck,
            ],
            [
                'label' => 'Tagihan siswa',
                'description' => 'Pantau tagihan aktif',
                'url' => FinanceBillResource::getUrl('index'),
                'icon' => Heroicon::OutlinedReceiptPercent,
            ],
            [
                'label' => 'Pembayaran',
                'description' => 'Lihat riwayat pembayaran',
                'url' => FinancePaymentResource::getUrl('index'),
                'icon' => Heroicon::OutlinedBanknotes,
            ],
            [
                'label' => 'Kalender',
                'description' => 'Lihat agenda SSB',
                'url' => CalendarEventResource::getUrl('index'),
                'icon' => Heroicon::OutlinedCalendar,
            ],
        ];
    }
}
