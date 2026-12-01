<?php

namespace App\Filament\App\Resources\TrainingSessions;

use App\Exceptions\ApiException;
use App\Filament\App\Resources\TenantResource;
use App\Models\Squad;
use App\Models\TrainingPeriod;
use App\Models\TrainingSession;
use App\Models\User;
use App\Services\AttendanceQrService;
use App\Services\TrainingSessionService;
use App\Support\RichEditorStorage;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Throwable;
use UnitEnum;

class TrainingSessionResource extends TenantResource
{
    protected static ?string $model = TrainingSession::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Latihan';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Manajemen Jadwal';

    protected static ?string $modelLabel = 'Manajemen Jadwal';

    protected static ?string $pluralModelLabel = 'Jadwal';

    protected static string $viewPermission = 'session.view';

    protected static ?string $createPermission = 'session.create';

    protected static ?string $updatePermission = 'session.update';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Textarea::make('notes')->label('Catatan')->rows(3)->readOnly(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('session_date')->label('Tanggal')->date()->sortable(),
                TextColumn::make('squad.name')->label('Tim')->searchable()->sortable(),
                TextColumn::make('start_time')->label('Mulai')->sortable(),
                TextColumn::make('end_time')->label('Selesai')->sortable(),
                TextColumn::make('status')
                    ->label('Status sesi')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        TrainingSession::STATUS_SCHEDULED => 'Terjadwal',
                        TrainingSession::STATUS_COMPLETED => 'Selesai',
                        TrainingSession::STATUS_CANCELLED => 'Dibatalkan',
                        default => 'Tidak diketahui',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        TrainingSession::STATUS_SCHEDULED => 'info',
                        TrainingSession::STATUS_COMPLETED => 'success',
                        TrainingSession::STATUS_CANCELLED => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('attendance_status')
                    ->label('Status absensi')
                    ->state(fn (TrainingSession $record): string => static::attendanceStatusLabel($record))
                    ->badge()
                    ->color(fn (TrainingSession $record): string => static::attendanceStatusColor($record)),
                TextColumn::make('attendance_opened_at')->label('Absensi dibuka')->dateTime()->timezone(fn (): string => static::tenantTimezone()),
            ])
            ->filters([
                SelectFilter::make('status')->options([
                    TrainingSession::STATUS_SCHEDULED => 'Terjadwal',
                    TrainingSession::STATUS_COMPLETED => 'Selesai',
                    TrainingSession::STATUS_CANCELLED => 'Dibatalkan',
                ]),
            ])
            ->recordActions([
                Action::make('editSnapshot')
                    ->label('Edit Sesi')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->iconButton()
                    ->tooltip('Edit sesi')
                    ->schema(static::snapshotFormComponents())
                    ->fillForm(fn (TrainingSession $record): array => $record->only([
                        'session_date', 'start_time', 'end_time', 'training_period_id', 'location', 'training_focus_id', 'training_focus_description_id', 'notes_id',
                    ]))
                    ->visible(fn (TrainingSession $record): bool => static::canEdit($record))
                    ->action(function (TrainingSession $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);

                        static::runSessionAction(
                            fn (): TrainingSession => app(TrainingSessionService::class)->update($user, $record, $data),
                            'Sesi berhasil diperbarui',
                        );
                    }),
                Action::make('reschedule')
                    ->label('Reschedule')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->iconButton()
                    ->tooltip('Jadwalkan ulang sesi')
                    ->schema([
                        DatePicker::make('session_date')->label('Tanggal')->required(),
                        TimePicker::make('start_time')->label('Mulai')->seconds(false)->required(),
                        TimePicker::make('end_time')->label('Selesai')->seconds(false)->required(),
                    ])
                    ->fillForm(fn (TrainingSession $record): array => $record->only(['session_date', 'start_time', 'end_time']))
                    ->visible(fn (TrainingSession $record): bool => static::canAction($record, 'session.reschedule'))
                    ->action(function (TrainingSession $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User && static::canAction($record, 'session.reschedule'), 403);

                        static::runSessionAction(
                            fn (): TrainingSession => app(TrainingSessionService::class)->reschedule($user, $record, $data),
                            'Sesi berhasil dijadwalkan ulang',
                        );
                    }),
                Action::make('openAttendance')
                    ->label('Buka Absensi')
                    ->color('info')
                    ->icon(Heroicon::OutlinedPlayCircle)
                    ->iconButton()
                    ->tooltip('Buka absensi')
                    ->visible(fn (TrainingSession $record): bool => static::canView($record)
                        && $record->status === TrainingSession::STATUS_SCHEDULED
                        && $record->attendance_opened_at === null
                        && static::allowsPermission('session.attendance.open'))
                    ->action(function (TrainingSession $record): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);

                        static::runSessionAction(
                            fn (): TrainingSession => app(TrainingSessionService::class)->openAttendance($user, $record),
                            'Absensi sesi berhasil dibuka',
                        );
                    }),
                Action::make('showQr')
                    ->label('Tampilkan QR')
                    ->icon(Heroicon::OutlinedQrCode)
                    ->iconButton()
                    ->tooltip('Tampilkan QR')
                    ->modalSubmitAction(false)
                    ->schema([
                        Placeholder::make('qr_preview')
                            ->label('QR Absensi')
                            ->content(fn (Get $get): Htmlable => new HtmlString(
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
                    ->fillForm(function (TrainingSession $record): array {
                        $code = app(AttendanceQrService::class)->issue($record);

                        return [
                            'qr_code' => $code,
                            'qr_image' => app(AttendanceQrService::class)->imageDataUri($code),
                        ];
                    })
                    ->visible(fn (TrainingSession $record): bool => static::canView($record)
                        && $record->attendance_opened_at !== null
                        && $record->attendance_closed_at === null
                        && static::allowsPermission('session.attendance.view'))
                    ->action(fn (): null => null),
                Action::make('closeAttendance')
                    ->label('Tutup Absensi')
                    ->color('warning')
                    ->icon(Heroicon::OutlinedLockClosed)
                    ->iconButton()
                    ->tooltip('Tutup absensi')
                    ->requiresConfirmation()
                    ->visible(fn (TrainingSession $record): bool => static::canView($record)
                        && $record->attendance_opened_at !== null
                        && $record->attendance_closed_at === null
                        && static::allowsPermission('session.attendance.close'))
                    ->action(function (TrainingSession $record): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);

                        static::runSessionAction(
                            fn (): TrainingSession => app(TrainingSessionService::class)->closeAttendance($user, $record),
                            'Absensi sesi berhasil ditutup',
                        );
                    }),
                Action::make('complete')
                    ->label('Selesaikan')
                    ->color('success')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->iconButton()
                    ->tooltip('Selesaikan sesi')
                    ->requiresConfirmation()
                    ->visible(fn (TrainingSession $record): bool => static::canView($record)
                        && $record->status === TrainingSession::STATUS_SCHEDULED
                        && static::allowsPermission('session.complete'))
                    ->action(function (TrainingSession $record): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);

                        static::runSessionAction(
                            fn (): TrainingSession => app(TrainingSessionService::class)->complete($user, $record),
                            'Sesi berhasil diselesaikan',
                        );
                    }),
                Action::make('cancel')
                    ->label('Batalkan')
                    ->color('danger')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->iconButton()
                    ->tooltip('Batalkan sesi')
                    ->requiresConfirmation()
                    ->schema([Textarea::make('reason')->label('Alasan')->required()->rows(3)])
                    ->visible(fn (TrainingSession $record): bool => static::canView($record)
                        && $record->status === TrainingSession::STATUS_SCHEDULED
                        && static::allowsPermission('session.cancel'))
                    ->action(function (TrainingSession $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);

                        static::runSessionAction(
                            fn (): TrainingSession => app(TrainingSessionService::class)->cancel($user, $record, $data['reason']),
                            'Sesi berhasil dibatalkan',
                        );
                    }),
            ])
            ->poll('10s');
    }

    public static function attendanceStatusLabel(TrainingSession $record): string
    {
        return match ($record->attendanceStatus()) {
            'open' => 'Dibuka',
            'closed' => 'Ditutup',
            default => 'Belum dibuka',
        };
    }

    public static function attendanceStatusColor(TrainingSession $record): string
    {
        return match ($record->attendanceStatus()) {
            'open' => 'warning',
            'closed' => 'gray',
            default => 'info',
        };
    }

    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();

        if (
            ! $user instanceof User
            || $user->tenant_id === null
            || (
                ! $user->hasRole('admin')
                && ! $user->hasPermission('session.view')
            )
        ) {
            return parent::getEloquentQuery()
                ->whereRaw('1 = 0');
        }

        return app(TrainingSessionService::class)
            ->queryForWeb($user)
            ->orderByDesc('training_sessions.session_date')
            ->orderByDesc('training_sessions.start_time')
            ->orderByDesc('training_sessions.id');
    }

    public static function canView(Model $record): bool
    {
        $user = auth()->user();

        return $record instanceof TrainingSession
            && $user instanceof User
            && (string) $record->tenant_id === (string) $user->tenant_id
            && parent::canView($record);
    }

    protected static function allowsPermission(string $permission): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission($permission));
    }

    protected static function canAction(TrainingSession $record, string $permission): bool
    {
        return static::canView($record) && static::allowsPermission($permission) && $record->status === TrainingSession::STATUS_SCHEDULED && $record->attendance_opened_at === null;
    }

    /** @return array<int, Component> */
    public static function createFormComponents(): array
    {
        return [
            Hidden::make('training_period_id')
                ->default(fn (): ?string => TrainingPeriod::query()
                    ->where('tenant_id', auth()->user()?->tenant_id)
                    ->where('is_active', true)
                    ->value('id')),
            TextInput::make('active_period_label')
                ->label('Periode akademik aktif')
                ->default(fn (): string => static::activePeriodLabel())
                ->disabled()
                ->dehydrated(false),
            Select::make('squad_id')
                ->label('Tim')
                ->options(fn (): array => Squad::query()
                    ->where('tenant_id', auth()->user()?->tenant_id)
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all())
                ->searchable()
                ->preload()
                ->required(),
            ...static::snapshotFormComponents(),
        ];
    }

    /** @return array<int, Component> */
    public static function snapshotFormComponents(): array
    {
        return [
            DatePicker::make('session_date')->label('Tanggal')->required(),
            TimePicker::make('start_time')->label('Mulai')->seconds(false)->required(),
            TimePicker::make('end_time')->label('Selesai')->seconds(false)->after('start_time')->required(),
            TextInput::make('location')->label('Lokasi')->maxLength(150),
            TextInput::make('training_focus_id')
                ->label('Materi')
                ->helperText('Sesi ini hanya berlaku pada tanggal yang dipilih. Untuk latihan berulang, gunakan Data Jadwal Latihan.')
                ->maxLength(150),
            RichEditorStorage::configure(
                RichEditor::make('training_focus_description_id')->label('Deskripsi materi')->nullable()->columnSpanFull(),
                'rich-editor/training-sessions',
            ),
            Textarea::make('notes_id')->label('Catatan')->rows(3),
        ];
    }

    protected static function recordIsAccessible(Model $record): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $user->tenant_id !== null
            && ($user->hasRole('admin') || $user->hasPermission('session.view'))
            && static::getEloquentQuery()->whereKey($record->getKey())->exists();
    }

    public static function runSessionAction(Closure $callback, string $successTitle): void
    {
        try {
            $callback();

            Notification::make()
                ->success()
                ->title($successTitle)
                ->send();
        } catch (ApiException $exception) {
            Notification::make()
                ->danger()
                ->title(match ($exception->errorCode) {
                    'SESSION_OVERLAP', 'SESSION_COACH_OVERLAP' => 'Sesi bertabrakan',
                    'SESSION_ALREADY_SCHEDULED' => 'Sesi sudah tersedia',
                    'SESSION_OUTSIDE_PERIOD' => 'Tanggal sesi di luar periode',
                    'TRAINING_PERIOD_ACTIVE_NOT_FOUND' => 'Periode akademik aktif belum tersedia',
                    default => 'Sesi tidak dapat diproses',
                })
                ->body($exception->getMessage())
                ->send();
        } catch (Throwable $exception) {
            report($exception);

            Notification::make()
                ->danger()
                ->title('Sesi tidak dapat diproses')
                ->body('Terjadi kesalahan saat menyimpan sesi. Silakan coba lagi.')
                ->send();
        }
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageTrainingSessions::route('/'),
        ];
    }

    public static function activePeriodLabel(): string
    {
        $period = TrainingPeriod::query()
            ->where('tenant_id', auth()->user()?->tenant_id)
            ->where('is_active', true)
            ->first();

        return $period === null
            ? 'Belum ada periode akademik aktif'
            : sprintf(
                '%s (%s - %s)',
                $period->name,
                $period->start_date->format('d/m/Y'),
                $period->end_date->format('d/m/Y'),
            );
    }
}
