<?php

namespace App\Filament\App\Resources\Schedules\Pages;

use App\Filament\App\Pages\BulkSchedules;
use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Resources\Schedules\ScheduleResource;
use App\Models\TrainingPeriod;
use App\Models\TrainingScheduleTemplate;
use App\Models\User;
use App\Services\ScheduleTemplateService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Support\Htmlable;

class ManageSchedules extends ManageTenantRecords
{
    protected static string $resource = ScheduleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('bulkSchedule')
                ->label('Tambah Jadwal Massal')
                ->url(BulkSchedules::getUrl())
                ->visible(fn (): bool => ScheduleResource::canCreate()),
            Action::make('createSchedule')
                ->label('Tambah Jadwal')
                ->modalDescription('Buat satu jadwal latihan untuk periode akademik aktif.')
                ->modalWidth('4xl')
                ->modalSubmitActionLabel('Simpan Jadwal')
                ->modalCancelActionLabel('Batal')
                ->schema(ScheduleResource::scheduleFormComponents(true))
                ->visible(fn (): bool => ScheduleResource::canCreate())
                ->action(function (array $data): void {
                    $user = auth()->user();
                    abort_unless($user instanceof User, 403);

                    $activePeriodId = TrainingPeriod::query()
                        ->where('tenant_id', $user->tenant_id)
                        ->where('is_active', true)
                        ->value('id');
                    $existingSchedule = ScheduleResource::scheduleForSquadDay(
                        isset($data['squad_id']) ? (string) $data['squad_id'] : null,
                        $activePeriodId === null ? null : (string) $activePeriodId,
                        isset($data['day_of_week']) ? (int) $data['day_of_week'] : null,
                    );

                    if ($existingSchedule !== null) {
                        $dayLabel = ScheduleResource::dayOptions()[(int) $data['day_of_week']] ?? 'tersebut';

                        Notification::make()
                            ->warning()
                            ->title('Hari sudah diatur')
                            ->body("Jadwal untuk hari {$dayLabel} sudah diatur. Silakan pilih hari lain.")
                            ->send();

                        return;
                    }

                    ScheduleResource::runScheduleAction(
                        fn (): TrainingScheduleTemplate => app(ScheduleTemplateService::class)->create($user, $data),
                        'Jadwal berhasil dibuat',
                    );
                }),
        ];
    }

    public function getSubheading(): string | Htmlable | null
    {
        return 'Periode akademik aktif: ' . ScheduleResource::activePeriodLabel();
    }
}
