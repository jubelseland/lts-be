<?php

namespace App\Filament\App\Pages;

use App\Exceptions\ApiException;
use App\Filament\App\Resources\Schedules\ScheduleResource;
use App\Filament\Concerns\RequiresSubscriptionFeature;
use App\Models\Squad;
use App\Models\TrainingPeriod;
use App\Models\TrainingScheduleTemplate;
use App\Models\User;
use App\Services\ScheduleTemplateService;
use App\Support\RichEditorStorage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Throwable;
use UnitEnum;

class BulkSchedules extends Page
{
    use RequiresSubscriptionFeature;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string | UnitEnum | null $navigationGroup = 'Latihan';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Tambah Jadwal Massal';

    protected static ?string $slug = 'jadwal-latihan/massal';

    protected string $view = 'filament.app.pages.bulk-schedules';

    public function getBreadcrumbs(): array
    {
        return [
            ScheduleResource::getUrl('index') => 'Data Jadwal Latihan',
            'Tambah Jadwal Massal',
        ];
    }

    public function getBreadcrumb(): ?string
    {
        return 'Tambah Jadwal Massal';
    }

    public function getTitle(): string | Htmlable
    {
        return 'Tambah Jadwal Massal';
    }

    public ?string $squadId = null;

    public ?string $trainingPeriodId = null;

    public ?string $activePeriodLabel = null;

    public ?int $selectedDay = null;

    public ?string $editingScheduleId = null;

    public function mount(): void
    {
        $this->refreshActivePeriod();
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return static::includedInPlan() && $user instanceof User && ScheduleResource::canCreate();
    }

    /** @return Collection<int, Squad> */
    public function squads(): Collection
    {
        return Squad::query()
            ->where('tenant_id', auth()->user()?->tenant_id)
            ->select(['id', 'age_class_id', 'name'])
            ->with('ageClass:id,age')
            ->orderBy('name')
            ->get();
    }

    private function refreshActivePeriod(): void
    {
        $period = TrainingPeriod::query()
            ->where('tenant_id', auth()->user()?->tenant_id)
            ->where('is_active', true)
            ->select(['id', 'name', 'start_date', 'end_date'])
            ->first();

        $this->trainingPeriodId = $period?->getKey();
        $this->activePeriodLabel = $period === null
            ? null
            : sprintf(
                '%s (%s - %s)',
                $period->name,
                $period->start_date->format('d/m/Y'),
                $period->end_date->format('d/m/Y'),
            );
    }

    public function chooseDay(int $day): void
    {
        $this->refreshActivePeriod();

        if (blank($this->squadId) || blank($this->trainingPeriodId)) {
            Notification::make()
                ->warning()
                ->title('Jadwal belum siap dibuat')
                ->body(blank($this->trainingPeriodId) ? 'Belum ada periode akademik aktif.' : 'Pilih tim terlebih dahulu.')
                ->send();

            return;
        }

        $this->selectedDay = $day;
        $this->editingScheduleId = $this->scheduleForSelectedDay()?->getKey();
        $this->mountAction('addBulkSchedule');
    }

    /** @return array<int, array{label: string, detail: ?string, count: int}> */
    public function scheduleStatuses(): array
    {
        $statuses = [];

        foreach (ScheduleResource::dayOptions() as $day => $label) {
            $statuses[$day] = [
                'label' => 'Belum diatur',
                'detail' => null,
                'count' => 0,
            ];
        }

        if (blank($this->squadId) || blank($this->trainingPeriodId)) {
            return $statuses;
        }

        $schedules = TrainingScheduleTemplate::query()
            ->where('tenant_id', auth()->user()?->tenant_id)
            ->where('squad_id', $this->squadId)
            ->where('training_period_id', $this->trainingPeriodId)
            ->select(['id', 'day_of_week', 'start_time', 'end_time'])
            ->orderBy('start_time')
            ->get();

        foreach ($schedules->groupBy('day_of_week') as $day => $daySchedules) {
            $day = (int) $day;
            $times = $daySchedules->map(fn (TrainingScheduleTemplate $schedule): string => sprintf('%s - %s', $schedule->start_time, $schedule->end_time))->implode(', ');
            $count = $daySchedules->count();

            if (array_key_exists($day, $statuses)) {
                $statuses[$day] = [
                    'label' => $count > 1 ? $count . ' jadwal tersimpan' : 'Sudah diatur',
                    'detail' => $times,
                    'count' => $count,
                ];
            }
        }

        return $statuses;
    }

    private function scheduleForSelectedDay(): ?TrainingScheduleTemplate
    {
        if ($this->selectedDay === null || blank($this->squadId) || blank($this->trainingPeriodId)) {
            return null;
        }

        return TrainingScheduleTemplate::query()
            ->where('tenant_id', auth()->user()?->tenant_id)
            ->where('squad_id', $this->squadId)
            ->where('training_period_id', $this->trainingPeriodId)
            ->where('day_of_week', $this->selectedDay)
            ->select(['id', 'day_of_week', 'start_time', 'end_time', 'location', 'training_focus', 'training_focus_description'])
            ->orderBy('start_time')
            ->first();
    }

    /** @return array<string, mixed> */
    private function selectedScheduleForm(): array
    {
        $schedule = $this->scheduleForSelectedDay();
        $dayLabel = ScheduleResource::dayOptions()[$this->selectedDay] ?? '-';

        if ($schedule === null) {
            return [
                'day_of_week' => $this->selectedDay,
                'day_label' => $dayLabel,
            ];
        }

        return [
            ...$schedule->only(['day_of_week', 'start_time', 'end_time', 'location', 'training_focus_id', 'training_focus_description_id']),
            'day_label' => $dayLabel,
        ];
    }

    public function addBulkScheduleAction(): Action
    {
        return Action::make('addBulkSchedule')
            ->label('Tambah Jadwal')
            ->icon(Heroicon::OutlinedCalendarDays)
            ->modalHeading(fn (): string => ($this->editingScheduleId === null ? 'Tambah jadwal ' : 'Edit jadwal ') . (ScheduleResource::dayOptions()[$this->selectedDay] ?? 'mingguan'))
            ->modalSubmitActionLabel(fn (): string => $this->editingScheduleId === null ? 'Simpan jadwal' : 'Perbarui jadwal')
            ->modalCancelActionLabel('Batal')
            ->modalWidth('2xl')
            ->fillForm(fn (): array => $this->selectedScheduleForm())
            ->schema([
                Section::make('Waktu latihan')
                    ->schema([
                        Grid::make(2)
                            ->schema([
                                Hidden::make('day_of_week')
                                    ->default(fn (): ?int => $this->selectedDay)
                                    ->required(),
                                TextInput::make('day_label')
                                    ->label('Hari latihan')
                                    ->default(fn (): string => ScheduleResource::dayOptions()[$this->selectedDay] ?? '-')
                                    ->disabled()
                                    ->dehydrated(false),
                                TimePicker::make('start_time')
                                    ->label('Jam mulai')
                                    ->seconds(false)
                                    ->required(),
                                TimePicker::make('end_time')
                                    ->label('Jam selesai')
                                    ->seconds(false)
                                    ->after('start_time')
                                    ->required(),
                            ]),
                    ]),
                Section::make('Detail tambahan')
                    ->schema([
                        TextInput::make('location')
                            ->label('Lokasi')
                            ->placeholder('Contoh: Lapangan Utama')
                            ->maxLength(150),
                        Textarea::make('training_focus_id')
                            ->label('Materi')
                            ->placeholder('Contoh: Teknik dasar dan permainan kecil')
                            ->rows(3)
                            ->maxLength(150),
                        RichEditorStorage::configure(
                            RichEditor::make('training_focus_description_id')
                                ->label('Deskripsi materi')
                                ->nullable()
                                ->columnSpanFull(),
                            'rich-editor/schedules',
                        ),
                    ]),
            ])
            ->action(function (array $data): void {
                $user = auth()->user();
                abort_unless($user instanceof User, 403);

                $this->refreshActivePeriod();

                if (blank($this->squadId) || blank($this->trainingPeriodId)) {
                    Notification::make()
                        ->warning()
                        ->title('Jadwal belum siap dibuat')
                        ->body(blank($this->trainingPeriodId) ? 'Belum ada periode akademik aktif.' : 'Tim belum dipilih.')
                        ->send();

                    return;
                }

                $selectedDay = $this->selectedDay;

                if ($selectedDay === null || ! array_key_exists($selectedDay, ScheduleResource::dayOptions())) {
                    Notification::make()
                        ->warning()
                        ->title('Hari latihan tidak valid')
                        ->body('Silakan pilih hari dari matriks jadwal.')
                        ->send();

                    return;
                }

                $data['day_of_week'] = $selectedDay;

                if (! Squad::query()->where('tenant_id', $user->tenant_id)->whereKey($this->squadId)->exists()) {
                    Notification::make()
                        ->danger()
                        ->title('Tim tidak ditemukan')
                        ->body('Silakan pilih tim yang masih tersedia.')
                        ->send();

                    return;
                }

                $isEditing = $this->editingScheduleId !== null;

                try {
                    if ($isEditing) {
                        $schedule = TrainingScheduleTemplate::query()
                            ->where('tenant_id', $user->tenant_id)
                            ->where('squad_id', $this->squadId)
                            ->where('training_period_id', $this->trainingPeriodId)
                            ->whereKey($this->editingScheduleId)
                            ->first();

                        if ($schedule === null) {
                            Notification::make()
                                ->danger()
                                ->title('Jadwal tidak ditemukan')
                                ->body('Data jadwal mungkin sudah diubah atau dihapus.')
                                ->send();

                            return;
                        }

                        app(ScheduleTemplateService::class)->update($user, (string) $schedule->getKey(), [
                            ...$data,
                            'training_period_id' => $this->trainingPeriodId,
                        ]);
                    } else {
                        app(ScheduleTemplateService::class)->create($user, [
                            ...$data,
                            'squad_id' => $this->squadId,
                            'training_period_id' => $this->trainingPeriodId,
                            'is_active' => true,
                        ]);
                    }
                } catch (ApiException $exception) {
                    Notification::make()
                        ->danger()
                        ->title('Jadwal tidak dapat dibuat')
                        ->body($exception->getMessage())
                        ->send();

                    return;
                } catch (Throwable $exception) {
                    report($exception);

                    Notification::make()
                        ->danger()
                        ->title('Jadwal tidak dapat dibuat')
                        ->body('Terjadi kesalahan saat menyimpan jadwal. Silakan coba lagi.')
                        ->send();

                    return;
                }

                $this->selectedDay = null;
                $this->editingScheduleId = null;
                Notification::make()
                    ->success()
                    ->title($isEditing ? 'Jadwal berhasil diperbarui' : 'Jadwal berhasil dibuat')
                    ->send();
            });
    }
}
