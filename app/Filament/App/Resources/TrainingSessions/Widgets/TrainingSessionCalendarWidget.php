<?php

namespace App\Filament\App\Resources\TrainingSessions\Widgets;

use App\Filament\App\Resources\TrainingSessions\TrainingSessionResource;
use App\Models\AgeClass;
use App\Models\Squad;
use App\Models\TrainingPeriod;
use App\Models\TrainingSession;
use App\Models\User;
use App\Services\AttendanceQrService;
use App\Services\TrainingSessionService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TimePicker;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Guava\Calendar\Contracts\HasCalendar;
use Guava\Calendar\Enums\CalendarViewType;
use Guava\Calendar\Filament\CalendarWidget;
use Guava\Calendar\ValueObjects\DateClickInfo;
use Guava\Calendar\ValueObjects\EventClickInfo;
use Guava\Calendar\ValueObjects\FetchInfo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

class TrainingSessionCalendarWidget extends CalendarWidget
{
    protected string $view = 'filament.app.widgets.training-session-calendar';

    protected CalendarViewType $calendarView = CalendarViewType::DayGridMonth;

    protected bool $dateClickEnabled = true;

    protected bool $eventClickEnabled = true;

    protected bool $eventDragEnabled = false;

    protected bool $eventResizeEnabled = false;

    protected ?string $locale = 'id';

    protected string | HtmlString | null | bool $heading = false;

    protected $queryString = [
        'selectedAgeClassId' => [
            'as' => 'age_class_id',
            'except' => '',
        ],
        'selectedSquadId' => [
            'as' => 'squad_id',
            'except' => '',
        ],
    ];

    public ?string $selectedAgeClassId = null;

    public ?string $selectedSquadId = null;

    public ?string $notificationSessionId = null;

    public ?string $notificationDate = null;

    public function mount(): void
    {
        $user = auth()->user();
        $sessionId = request()->query('notification_session_id');

        if (! $user instanceof User || ! is_string($sessionId) || blank($sessionId)) {
            $this->normalizeSelectionFromQueryString();

            return;
        }

        $session = TrainingSession::query()
            ->where('tenant_id', $user->tenant_id)
            ->with('squad')
            ->whereKey($sessionId)
            ->first();

        if (! $session instanceof TrainingSession || ! TrainingSessionResource::canView($session)) {
            $this->normalizeSelectionFromQueryString();

            return;
        }

        $this->notificationSessionId = (string) $session->getKey();
        $this->notificationDate = $session->session_date?->toDateString();
        $this->selectedSquadId = $session->squad_id;
        $this->selectedAgeClassId = $session->squad?->age_class_id;
    }

    private function normalizeSelectionFromQueryString(): void
    {
        if (blank($this->selectedAgeClassId)) {
            $this->selectedSquadId = null;

            return;
        }

        if ($this->selectedAgeClass() === null) {
            $this->selectedAgeClassId = null;
            $this->selectedSquadId = null;

            return;
        }

        if (
            filled($this->selectedSquadId)
            && $this->selectedSquad() === null
        ) {
            $this->selectedSquadId = null;
        }
    }

    public function openSessionFromNotification(string $sessionId): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        $session = TrainingSession::query()
            ->where('tenant_id', $user->tenant_id)
            ->with('squad')
            ->whereKey($sessionId)
            ->firstOrFail();
        abort_unless(TrainingSessionResource::canView($session), 403);

        $this->notificationSessionId = (string) $session->getKey();
        $this->notificationDate = $session->session_date?->toDateString();
        $this->selectedSquadId = $session->squad_id;
        $this->selectedAgeClassId = $session->squad?->age_class_id;
        $this->setEventRecord($session);
        $this->mountAction('sessionDetails');
    }

    protected function onDateClick(DateClickInfo $info): void
    {
        if (! TrainingSessionResource::canCreate()) {
            return;
        }

        if ($this->selectedSquad() === null) {
            Notification::make()
                ->warning()
                ->title('Pilih tim terlebih dahulu')
                ->body('Pilih kelompok usia dan tim sebelum menambahkan jadwal custom.')
                ->send();

            return;
        }

        $user = auth()->user();

        if ($user instanceof User && TrainingSession::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('squad_id', $this->selectedSquadId)
            ->whereDate('session_date', $info->date->toDateString())
            ->where('status', TrainingSession::STATUS_SCHEDULED)
            ->exists()) {
            Notification::make()
                ->warning()
                ->title('Sesi sudah tersedia')
                ->body('Tim ini sudah memiliki sesi latihan pada tanggal tersebut.')
                ->send();

            return;
        }

        $this->mountAction('createSession');
    }

    public function createSessionAction(): Action
    {
        return Action::make('createSession')
            ->label('Tambah Jadwal Custom')
            ->modalHeading('Tambah Jadwal Custom')
            ->modalDescription('Jadwal ini hanya berlaku pada tanggal yang dipilih.')
            ->modalSubmitActionLabel('Simpan Jadwal')
            ->schema([
                Hidden::make('squad_id')
                    ->required(),
                Hidden::make('training_period_id'),
                Placeholder::make('selected_squad_label')
                    ->label('Tim')
                    ->content(fn (): string => $this->selectedSquad()?->name ?? '-'),
                ...TrainingSessionResource::snapshotFormComponents(),
            ])
            ->mountUsing(function (Schema $schema): void {
                $calendarContext = $this->getCalendarContextInfo();

                $schema->fill([
                    'squad_id' => $this->selectedSquadId,
                    'training_period_id' => TrainingPeriod::query()
                        ->where('tenant_id', auth()->user()?->tenant_id)
                        ->where('is_active', true)
                        ->value('id'),
                    'session_date' => $calendarContext instanceof DateClickInfo
                        ? $calendarContext->date->toDateString()
                        : null,
                ]);
            })
            ->visible(fn (): bool => TrainingSessionResource::canCreate()
                && $this->selectedSquad() !== null)
            ->action(function (array $data): void {
                $user = auth()->user();

                abort_unless(
                    $user instanceof User
                    && TrainingSessionResource::canCreate()
                    && $this->selectedSquad() !== null,
                    403,
                );

                $data['squad_id'] = $this->selectedSquadId;
                $data['tournament_team_id'] = null;

                TrainingSessionResource::runSessionAction(
                    fn (): TrainingSession => app(TrainingSessionService::class)->create($user, $data),
                    'Jadwal custom berhasil dibuat',
                );
            })
            ->after(function (HasCalendar $livewire): void {
                $livewire->refreshRecords();
            });
    }

    protected function onEventClick(EventClickInfo $info, Model $event, ?string $action = null): void
    {
        abort_unless($event instanceof TrainingSession, 404);

        $session = $this->getEloquentQuery(TrainingSession::class)
            ->whereKey($event->getKey())
            ->firstOrFail();
        abort_unless($session instanceof TrainingSession && TrainingSessionResource::canView($session), 403);

        $this->setEventRecord($session);
        $this->mountAction('sessionDetails');
    }

    public function getEventRecord(): ?Model
    {
        $record = parent::getEventRecord();

        if (! $record instanceof TrainingSession) {
            return $record;
        }

        return $this->getEloquentQuery(TrainingSession::class)
            ->whereKey($record->getKey())
            ->firstOrFail();
    }

    public function sessionDetailsAction(): Action
    {
        $sessionActions = [
            $this->rescheduleSessionContextMenuAction(),
            $this->openAttendanceContextMenuAction(),
            $this->showQrContextMenuAction(),
            $this->completeAttendanceContextMenuAction(),
            $this->completeSessionContextMenuAction(),
            $this->cancelSessionContextMenuAction(),
        ];

        foreach ($sessionActions as $sessionAction) {
            $sessionAction->extraAttributes([]);

            if ($sessionAction->getName() !== 'calendarContextShowQr') {
                $sessionAction->cancelParentActions();
            }
        }

        return $this->editSessionContextMenuAction()
            ->name('sessionDetails')
            ->extraAttributes([])
            ->modalHeading('Sesi Latihan')
            ->modalWidth(Width::FiveExtraLarge)
            ->extraModalWindowAttributes([
                'class' => 'ssb-training-session-modal',
            ])
            ->visible(fn (?TrainingSession $record): bool => $record instanceof TrainingSession
                && TrainingSessionResource::canView($record))
            ->modalSubmitAction(fn (Action $action, TrainingSession $record): Action => $action
                ->visible($this->canEditSession($record)))
            ->schema([
                Grid::make(['default' => 1, 'lg' => 3])
                    ->schema([
                        Section::make('Ubah Data Sesi')
                            ->description(fn (TrainingSession $record): ?string => $this->canEditSession($record)
                                ? null
                                : 'Data sesi ini hanya dapat dilihat.')
                            ->schema(TrainingSessionResource::snapshotFormComponents())
                            ->disabled(fn (TrainingSession $record): bool => ! $this->canEditSession($record))
                            ->columnSpan(['default' => 1, 'lg' => 2]),
                        Section::make('Aksi Sesi')
                            ->description('Aksi berlaku pada data sesi yang sudah tersimpan.')
                            ->schema(array_map(
                                fn (Action $action): Actions => Actions::make([$action])->fullWidth()->columnSpanFull(),
                                $sessionActions,
                            ))
                            ->columnSpan(1),
                    ])
                    ->columnSpanFull(),
            ]);
    }

    /**
     * @return Collection<int, AgeClass>
     */
    public function ageClasses(): Collection
    {
        $user = auth()->user();

        if (
            ! $user instanceof User
            || $user->tenant_id === null
        ) {
            return new Collection;
        }

        $activePeriodId = $this->activeTrainingPeriodId($user);

        if ($activePeriodId === null) {
            return new Collection;
        }

        return AgeClass::query()
            ->select(['age_classes.id', 'age_classes.tenant_id', 'age_classes.name', 'age_classes.age'])
            ->where('age_classes.tenant_id', $user->tenant_id)
            ->where('age_classes.is_active', true)
            ->whereHas('squads', function (Builder $squadQuery) use ($user, $activePeriodId): void {
                $squadQuery
                    ->where('squads.tenant_id', $user->tenant_id)
                    ->where('squads.is_active', true)
                    ->whereHas('scheduleTemplates', fn (Builder $scheduleQuery): Builder => $scheduleQuery
                        ->where('training_schedule_templates.tenant_id', $user->tenant_id)
                        ->where('training_schedule_templates.training_period_id', $activePeriodId));
            })
            ->orderBy('age')
            ->orderBy('name')
            ->get();
    }

    /**
     * @return Collection<int, Squad>
     */
    public function squads(): Collection
    {
        $user = auth()->user();

        if (
            ! $user instanceof User
            || $user->tenant_id === null
            || blank($this->selectedAgeClassId)
        ) {
            return new Collection;
        }

        $activePeriodId = $this->activeTrainingPeriodId($user);

        if ($activePeriodId === null) {
            return new Collection;
        }

        return Squad::query()
            ->select(['squads.id', 'squads.tenant_id', 'squads.age_class_id', 'squads.name'])
            ->where('squads.tenant_id', $user->tenant_id)
            ->where('age_class_id', $this->selectedAgeClassId)
            ->where('squads.is_active', true)
            ->whereHas('scheduleTemplates', fn (Builder $scheduleQuery): Builder => $scheduleQuery
                ->where('training_schedule_templates.tenant_id', $user->tenant_id)
                ->where('training_schedule_templates.training_period_id', $activePeriodId))
            ->orderBy('name')
            ->get();
    }

    private function activeTrainingPeriodId(User $user): ?string
    {
        return TrainingPeriod::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('is_active', true)
            ->value('id');
    }

    public function selectedAgeClass(): ?AgeClass
    {
        return $this->ageClasses()
            ->firstWhere('id', $this->selectedAgeClassId);
    }

    public function selectedSquad(): ?Squad
    {
        return $this->squads()
            ->firstWhere('id', $this->selectedSquadId);
    }

    public function updatedSelectedAgeClassId(?string $value = null): void
    {
        $this->selectedSquadId = null;

        if (
            filled($value)
            && $this->ageClasses()->firstWhere('id', $value) === null
        ) {
            $this->selectedAgeClassId = null;

            Notification::make()
                ->warning()
                ->title('Kelompok usia tidak ditemukan')
                ->body('Silakan pilih kelompok usia yang tersedia.')
                ->send();
        }

        $this->refreshRecords();
    }

    public function updatedSelectedSquadId(?string $value = null): void
    {
        if (blank($value)) {
            $this->refreshRecords();

            return;
        }

        if (blank($this->selectedAgeClassId)) {
            $this->selectedSquadId = null;

            Notification::make()
                ->warning()
                ->title('Kelompok usia belum dipilih')
                ->body('Pilih kelompok usia terlebih dahulu sebelum memilih tim.')
                ->send();

            $this->refreshRecords();

            return;
        }

        if (
            $this->selectedSquad() === null
        ) {
            $this->selectedSquadId = null;

            Notification::make()
                ->warning()
                ->title('Tim tidak ditemukan')
                ->body('Tim tersebut tidak tersedia pada kelompok usia yang dipilih.')
                ->send();
        }

        $this->refreshRecords();
    }

    /**
     * @return Builder<TrainingSession>
     */
    protected function getEvents(FetchInfo $info): Builder
    {
        $user = auth()->user();

        /*
        |--------------------------------------------------------------------------
        | PENTING
        |--------------------------------------------------------------------------
        |
        | JANGAN:
        |
        | ->whereKey('__no_training_session_selection__')
        |
        | karena training_sessions.id = UUID PostgreSQL.
        |
        | Query 1 = 0 memberikan empty result tanpa mencoba memasukkan
        | nilai palsu ke kolom UUID.
        |
        */

        if (
            ! $user instanceof User
            || blank($this->selectedAgeClassId)
            || blank($this->selectedSquadId)
        ) {
            return TrainingSession::query()
                ->whereRaw('1 = 0');
        }

        return app(TrainingSessionService::class)
            ->queryForWeb($user)
            ->where('squad_id', $this->selectedSquadId)
            ->whereHas(
                'squad',
                fn (Builder $query): Builder => $query
                    ->where(
                        'age_class_id',
                        $this->selectedAgeClassId
                    )
                    ->where('is_active', true)
            )
            ->whereDate(
                'session_date',
                '>=',
                $info->start->toDateString()
            )
            ->whereDate(
                'session_date',
                '<',
                $info->end->toDateString()
            )
            ->orderBy('session_date')
            ->orderBy('start_time');
    }

    /*
    |--------------------------------------------------------------------------
    | RIGHT CLICK MENU
    |--------------------------------------------------------------------------
    |
    | Semua action di bawah akan dihitung server-side oleh Guava.
    |
    | Jadi action yang user tidak punya permission untuk jalankan
    | tidak akan muncul.
    |
    */

    protected function getEventClickContextMenuActions(): array
    {
        return [
            $this->editSessionContextMenuAction(),

            $this->rescheduleSessionContextMenuAction(),

            $this->openAttendanceContextMenuAction(),

            $this->showQrContextMenuAction(),

            $this->completeAttendanceContextMenuAction(),

            $this->completeSessionContextMenuAction(),

            $this->cancelSessionContextMenuAction(),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | EDIT SESI
    |--------------------------------------------------------------------------
    */

    public function editSessionContextMenuAction(): Action
    {
        return Action::make('calendarContextEditSession')
            ->label('Edit Sesi')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->extraAttributes([
                'x-on:click' => 'closeMenu()',
            ])
            ->modalHeading('Edit Sesi Latihan')
            ->modalSubmitActionLabel('Simpan Perubahan')
            ->model(TrainingSession::class)
            ->record(
                fn (HasCalendar $livewire): ?Model => $livewire->getEventRecord()
            )
            ->schema(
                TrainingSessionResource::snapshotFormComponents()
            )
            ->fillForm(
                fn (TrainingSession $record): array => $record->only([
                    'session_date',
                    'start_time',
                    'end_time',
                    'location',
                    'training_focus_id',
                    'training_focus_description_id',
                    'notes_id',
                ])
            )
            ->visible(
                fn (?TrainingSession $record): bool => $record instanceof TrainingSession
                    && TrainingSessionResource::canEdit($record)
                    && $record->status === TrainingSession::STATUS_SCHEDULED
                    && $record->attendance_opened_at === null
            )
            ->action(function (
                TrainingSession $record,
                array $data
            ): void {
                $user = auth()->user();

                abort_unless(
                    $user instanceof User
                    && $this->canEditSession($record),
                    403
                );

                TrainingSessionResource::runSessionAction(
                    fn (): TrainingSession => app(TrainingSessionService::class)
                        ->update(
                            $user,
                            $record,
                            $data,
                        ),
                    'Sesi berhasil diperbarui',
                );
            })
            ->after(function (HasCalendar $livewire): void {
                $livewire->refreshRecords();
            });
    }

    /*
    |--------------------------------------------------------------------------
    | JADWALKAN ULANG
    |--------------------------------------------------------------------------
    */

    public function rescheduleSessionContextMenuAction(): Action
    {
        return Action::make('calendarContextRescheduleSession')
            ->label('Jadwalkan Ulang')
            ->icon(Heroicon::OutlinedArrowPath)
            ->extraAttributes([
                'x-on:click' => 'closeMenu()',
            ])
            ->modalHeading('Jadwalkan Ulang Sesi')
            ->modalSubmitActionLabel('Jadwalkan Ulang')
            ->model(TrainingSession::class)
            ->record(
                fn (HasCalendar $livewire): ?Model => $livewire->getEventRecord()
            )
            ->schema([
                DatePicker::make('session_date')
                    ->label('Tanggal')
                    ->required(),

                TimePicker::make('start_time')
                    ->label('Mulai')
                    ->seconds(false)
                    ->required(),

                TimePicker::make('end_time')
                    ->label('Selesai')
                    ->seconds(false)
                    ->after('start_time')
                    ->required(),
            ])
            ->fillForm(
                fn (TrainingSession $record): array => $record->only([
                    'session_date',
                    'start_time',
                    'end_time',
                ])
            )
            ->visible(
                fn (?TrainingSession $record): bool => $record instanceof TrainingSession
                    && $this->canReschedule($record)
            )
            ->action(function (
                TrainingSession $record,
                array $data
            ): void {
                $user = auth()->user();

                abort_unless(
                    $user instanceof User
                    && $this->canReschedule($record),
                    403
                );

                TrainingSessionResource::runSessionAction(
                    fn (): TrainingSession => app(TrainingSessionService::class)
                        ->reschedule(
                            $user,
                            $record,
                            $data,
                        ),
                    'Sesi berhasil dijadwalkan ulang',
                );
            })
            ->after(function (HasCalendar $livewire): void {
                $livewire->refreshRecords();
            });
    }

    /*
    |--------------------------------------------------------------------------
    | MULAI SESI / BUKA ABSENSI
    |--------------------------------------------------------------------------
    */

    public function openAttendanceContextMenuAction(): Action
    {
        return Action::make('calendarContextOpenAttendance')
            ->label('Mulai Sesi / Buka Absensi')
            ->icon(Heroicon::OutlinedPlayCircle)
            ->color('info')
            ->extraAttributes([
                'x-on:click' => 'closeMenu()',
            ])
            ->requiresConfirmation()
            ->modalHeading('Mulai Sesi')
            ->modalDescription(
                'Absensi pemain akan dibuka untuk sesi ini.'
            )
            ->modalSubmitActionLabel('Mulai Sesi')
            ->model(TrainingSession::class)
            ->record(
                fn (HasCalendar $livewire): ?Model => $livewire->getEventRecord()
            )
            ->visible(
                fn (?TrainingSession $record): bool => $record instanceof TrainingSession
                    && $this->canOpenAttendance($record)
            )
            ->action(function (
                TrainingSession $record
            ): void {
                $user = auth()->user();

                abort_unless(
                    $user instanceof User
                    && $this->canOpenAttendance($record),
                    403
                );

                TrainingSessionResource::runSessionAction(
                    fn (): TrainingSession => app(TrainingSessionService::class)
                        ->openAttendance(
                            $user,
                            $record,
                        ),
                    'Sesi dimulai dan absensi berhasil dibuka',
                );
            })
            ->after(function (HasCalendar $livewire): void {
                $livewire->refreshRecords();
            });
    }

    /*
    |--------------------------------------------------------------------------
    | TAMPILKAN QR
    |--------------------------------------------------------------------------
    */

    public function showQrContextMenuAction(): Action
    {
        return Action::make('calendarContextShowQr')
            ->label('Tampilkan QR Absensi')
            ->icon(Heroicon::OutlinedQrCode)
            ->extraAttributes([
                'x-on:click' => 'closeMenu()',
            ])
            ->modalHeading('QR Absensi')
            ->modalSubmitAction(false)
            ->model(TrainingSession::class)
            ->record(
                fn (HasCalendar $livewire): ?Model => $livewire->getEventRecord()
            )
            ->schema([
                Placeholder::make('qr_preview')
                    ->label('QR Absensi')
                    ->content(fn (Get $get): HtmlString => new HtmlString(
                        '<div class="flex flex-col items-center justify-center gap-4"><img src="' . e((string) $get('qr_image')) . '" alt="QR Absensi" class="h-72 w-72 rounded-lg"><a href="' . e((string) $get('qr_image')) . '" download="qr-absensi-' . e((string) $get('qr_code')) . '.svg" class="fi-btn fi-btn-size-md fi-color-primary inline-flex">Download QR</a></div>',
                    )),
                Placeholder::make('qr_code_display')
                    ->label('Kode QR')
                    ->content(fn (Get $get): HtmlString => new HtmlString(
                        '<div class="text-center text-4xl font-bold tracking-[0.5em]">' . e((string) $get('qr_code')) . '</div>',
                    )),
                Hidden::make('qr_code'),
                Hidden::make('qr_image'),
            ])
            ->fillForm(
                function (TrainingSession $record): array {
                    $code = app(AttendanceQrService::class)->issue($record);

                    return [
                        'qr_code' => $code,
                        'qr_image' => app(AttendanceQrService::class)->imageDataUri($code),
                    ];
                }
            )
            ->visible(
                fn (?TrainingSession $record): bool => $record instanceof TrainingSession
                    && TrainingSessionResource::canView($record)
                    && $this->allowsPermission(
                        'session.attendance.view'
                    )
                    && $record->attendance_opened_at !== null
                    && $record->attendance_closed_at === null
            )
            ->action(fn (): null => null);
    }

    /*
    |--------------------------------------------------------------------------
    | SELESAIKAN ABSENSI
    |--------------------------------------------------------------------------
    */

    public function completeAttendanceContextMenuAction(): Action
    {
        return Action::make('calendarContextCompleteAttendance')
            ->label('Tutup Absensi')
            ->icon(Heroicon::OutlinedLockClosed)
            ->color('warning')
            ->extraAttributes([
                'x-on:click' => 'closeMenu()',
            ])
            ->requiresConfirmation()
            ->modalHeading('Tutup Absensi')
            ->modalDescription(
                'QR absensi tidak dapat digunakan lagi setelah absensi ditutup.'
            )
            ->modalSubmitActionLabel('Tutup Absensi')
            ->model(TrainingSession::class)
            ->record(
                fn (HasCalendar $livewire): ?Model => $livewire->getEventRecord()
            )
            ->visible(
                fn (?TrainingSession $record): bool => $record instanceof TrainingSession
                    && $this->canCloseAttendance($record)
            )
            ->action(function (
                TrainingSession $record
            ): void {
                $user = auth()->user();

                abort_unless(
                    $user instanceof User
                    && $this->canCloseAttendance($record),
                    403
                );

                TrainingSessionResource::runSessionAction(
                    fn (): TrainingSession => app(TrainingSessionService::class)
                        ->closeAttendance(
                            $user,
                            $record,
                        ),
                    'Absensi sesi berhasil ditutup',
                );
            })
            ->after(function (HasCalendar $livewire): void {
                $livewire->refreshRecords();
            });
    }

    /*
    |--------------------------------------------------------------------------
    | SELESAIKAN SESI
    |--------------------------------------------------------------------------
    */

    public function completeSessionContextMenuAction(): Action
    {
        return Action::make('calendarContextCompleteSession')
            ->label('Selesaikan Sesi')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->extraAttributes([
                'x-on:click' => 'closeMenu()',
            ])
            ->requiresConfirmation()
            ->modalHeading('Selesaikan Sesi')
            ->modalDescription(
                'Sesi latihan akan ditandai sebagai selesai.'
            )
            ->modalSubmitActionLabel('Selesaikan Sesi')
            ->model(TrainingSession::class)
            ->record(
                fn (HasCalendar $livewire): ?Model => $livewire->getEventRecord()
            )
            ->visible(
                fn (?TrainingSession $record): bool => $record instanceof TrainingSession
                    && $this->canCompleteSession($record)
            )
            ->action(function (
                TrainingSession $record
            ): void {
                $user = auth()->user();

                abort_unless(
                    $user instanceof User
                    && $this->canCompleteSession($record),
                    403
                );

                TrainingSessionResource::runSessionAction(
                    fn (): TrainingSession => app(TrainingSessionService::class)
                        ->complete(
                            $user,
                            $record,
                        ),
                    'Sesi berhasil diselesaikan',
                );
            })
            ->after(function (HasCalendar $livewire): void {
                $livewire->refreshRecords();
            });
    }

    /*
    |--------------------------------------------------------------------------
    | BATALKAN SESI
    |--------------------------------------------------------------------------
    */

    public function cancelSessionContextMenuAction(): Action
    {
        return Action::make('calendarContextCancelSession')
            ->label('Batalkan Sesi')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->extraAttributes([
                'x-on:click' => 'closeMenu()',
            ])
            ->requiresConfirmation()
            ->modalHeading('Batalkan Sesi')
            ->modalDescription(
                'Sesi latihan akan ditandai sebagai dibatalkan.'
            )
            ->modalSubmitActionLabel('Batalkan Sesi')
            ->model(TrainingSession::class)
            ->record(
                fn (HasCalendar $livewire): ?Model => $livewire->getEventRecord()
            )
            ->schema([
                Textarea::make('reason')
                    ->label('Alasan')
                    ->required()
                    ->rows(3),
            ])
            ->visible(
                fn (?TrainingSession $record): bool => $record instanceof TrainingSession
                    && $this->canCancelSession($record)
            )
            ->action(function (
                TrainingSession $record,
                array $data
            ): void {
                $user = auth()->user();

                abort_unless(
                    $user instanceof User
                    && $this->canCancelSession($record),
                    403
                );

                TrainingSessionResource::runSessionAction(
                    fn (): TrainingSession => app(TrainingSessionService::class)
                        ->cancel(
                            $user,
                            $record,
                            $data['reason'],
                        ),
                    'Sesi berhasil dibatalkan',
                );
            })
            ->after(function (HasCalendar $livewire): void {
                $livewire->refreshRecords();
            });
    }

    /*
    |--------------------------------------------------------------------------
    | EVENT RECORD RESOLVER
    |--------------------------------------------------------------------------
    */

    protected function getEloquentQuery(
        string $model
    ): Builder {
        $user = auth()->user();

        /*
        |--------------------------------------------------------------------------
        | PENTING
        |--------------------------------------------------------------------------
        |
        | Jangan gunakan:
        |
        | whereKey('__no_training_session_event__')
        |
        | karena PK menggunakan UUID PostgreSQL.
        |
        */

        if (
            $model !== TrainingSession::class
            || ! $user instanceof User
        ) {
            return TrainingSession::query()
                ->whereRaw('1 = 0');
        }

        $query = app(TrainingSessionService::class)
            ->queryForWeb($user);

        if (blank($this->selectedSquadId)) {
            return $query;
        }

        return $query
            ->where('squad_id', $this->selectedSquadId)
            ->whereHas(
                'squad',
                fn (Builder $squadQuery): Builder => $squadQuery
                    ->where('age_class_id', $this->selectedAgeClassId)
                    ->where('is_active', true),
            );
    }

    /*
    |--------------------------------------------------------------------------
    | AUTHORIZATION HELPERS
    |--------------------------------------------------------------------------
    */

    private function allowsPermission(
        string $permission
    ): bool {
        $user = auth()->user();

        return $user instanceof User
            && (
                $user->hasRole('admin')
                || $user->hasPermission($permission)
            );
    }

    private function canReschedule(
        TrainingSession $record
    ): bool {
        return TrainingSessionResource::canView($record)
            && $this->allowsPermission('session.reschedule')
            && $record->status === TrainingSession::STATUS_SCHEDULED
            && $record->attendance_opened_at === null;
    }

    private function canEditSession(TrainingSession $record): bool
    {
        return TrainingSessionResource::canEdit($record)
            && $record->status === TrainingSession::STATUS_SCHEDULED
            && $record->attendance_opened_at === null;
    }

    private function canOpenAttendance(
        TrainingSession $record
    ): bool {
        return TrainingSessionResource::canView($record)
            && $this->allowsPermission('session.attendance.open')
            && $record->status === TrainingSession::STATUS_SCHEDULED
            && $record->attendance_opened_at === null;
    }

    private function canCloseAttendance(
        TrainingSession $record
    ): bool {
        return TrainingSessionResource::canView($record)
            && $this->allowsPermission('session.attendance.close')
            && $record->status === TrainingSession::STATUS_SCHEDULED
            && $record->attendance_opened_at !== null
            && $record->attendance_closed_at === null;
    }

    private function canCompleteSession(
        TrainingSession $record
    ): bool {
        return TrainingSessionResource::canView($record)
            && $this->allowsPermission('session.complete')
            && $record->status === TrainingSession::STATUS_SCHEDULED;
    }

    private function canCancelSession(
        TrainingSession $record
    ): bool {
        return TrainingSessionResource::canView($record)
            && $this->allowsPermission('session.cancel')
            && $record->status === TrainingSession::STATUS_SCHEDULED;
    }
}
