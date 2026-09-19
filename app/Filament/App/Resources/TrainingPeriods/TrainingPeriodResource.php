<?php

namespace App\Filament\App\Resources\TrainingPeriods;

use App\Actions\Training\SaveTrainingPeriod;
use App\Exceptions\ApiException;
use App\Filament\App\Resources\TenantResource;
use App\Models\TrainingPeriod;
use App\Models\User;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;
use Throwable;
use UnitEnum;

class TrainingPeriodResource extends TenantResource
{
    protected static ?string $model = TrainingPeriod::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Latihan';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Periode Akademik';

    protected static ?string $modelLabel = 'Periode Akademik';

    protected static ?string $pluralModelLabel = 'Periode Akademik';

    protected static string $viewPermission = 'training_period.view';

    protected static ?string $createPermission = 'training_period.create';

    protected static ?string $updatePermission = 'training_period.update';

    protected static array $formFields = ['name' => 'text', 'start_date' => 'date', 'end_date' => 'date', 'is_active' => 'boolean'];

    protected static array $tableFields = ['name' => 'text', 'start_date' => 'date', 'end_date' => 'date', 'is_active' => 'badge'];

    protected static array $filters = ['is_active' => ['true' => 'Aktif', 'false' => 'Tidak aktif']];

    public static function table(Table $table): Table
    {
        return parent::table($table)
            ->columns([
                TextColumn::make('name')->label('Nama periode')->searchable()->sortable(),
                TextColumn::make('start_date')->label('Mulai')->date()->sortable(),
                TextColumn::make('end_date')->label('Selesai')->date()->sortable(),
                TextColumn::make('is_active')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->recordActions([
                Action::make('editPeriod')
                    ->label('Edit')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->iconButton()
                    ->tooltip('Edit periode akademik')
                    ->schema(static::periodFormComponents())
                    ->fillForm(fn (TrainingPeriod $record): array => $record->toArray())
                    ->visible(fn (TrainingPeriod $record): bool => static::canEdit($record))
                    ->action(function (TrainingPeriod $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);

                        static::runPeriodAction(
                            fn (): TrainingPeriod => app(SaveTrainingPeriod::class)($user, $data, $record),
                            'Periode akademik diperbarui',
                        );
                    }),
                Action::make('activate')
                    ->label('Aktifkan')
                    ->color('success')
                    ->icon(Heroicon::OutlinedPlayCircle)
                    ->iconButton()
                    ->tooltip('Aktifkan periode akademik')
                    ->requiresConfirmation()
                    ->visible(fn (TrainingPeriod $record): bool => ! $record->is_active && static::canToggle('training_period.activate'))
                    ->action(function (TrainingPeriod $record): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);

                        static::runPeriodAction(
                            fn (): TrainingPeriod => app(SaveTrainingPeriod::class)($user, ['is_active' => true], $record, 'training_period.activate'),
                            'Periode akademik diaktifkan',
                        );
                    }),
                Action::make('deactivate')
                    ->label('Nonaktifkan')
                    ->color('warning')
                    ->icon(Heroicon::OutlinedPauseCircle)
                    ->iconButton()
                    ->tooltip('Nonaktifkan periode akademik')
                    ->requiresConfirmation()
                    ->visible(fn (TrainingPeriod $record): bool => $record->is_active && static::canToggle('training_period.deactivate'))
                    ->action(function (TrainingPeriod $record): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);

                        static::runPeriodAction(
                            fn (): TrainingPeriod => app(SaveTrainingPeriod::class)($user, ['is_active' => false], $record, 'training_period.deactivate'),
                            'Periode akademik dinonaktifkan',
                        );
                    }),
            ]);
    }

    /** @return array<int, Component> */
    public static function periodFormComponents(): array
    {
        return [
            TextInput::make('name')->label('Nama')->required()->maxLength(100),
            DatePicker::make('start_date')
                ->label('Mulai')
                ->required()
                ->rules(fn (DatePicker $component): Closure => static::periodOverlapRule($component))
                ->live(onBlur: true)
                ->afterStateUpdated(function (Set $set, ?string $state): void {
                    if (blank($state)) {
                        $set('end_date', null);

                        return;
                    }

                    try {
                        $set('end_date', Carbon::parse($state)
                            ->addMonthsNoOverflow(4)
                            ->subDay()
                            ->toDateString());
                    } catch (Throwable) {
                        $set('end_date', null);
                    }
                }),
            DatePicker::make('end_date')
                ->label('Selesai (4 bulan)')
                ->required()
                ->readOnly()
                ->afterOrEqual('start_date')
                ->helperText('Periode akademik berlangsung selama 4 bulan.'),
            Toggle::make('is_active')
                ->label('Aktif')
                ->default(true)
                ->helperText('Periode aktif digunakan otomatis untuk jadwal. Hanya satu periode dapat aktif.'),
        ];
    }

    public static function runPeriodAction(Closure $callback, string $successTitle): void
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
                    'TRAINING_PERIOD_OVERLAP' => 'Periode bertabrakan',
                    'TRAINING_PERIOD_NAME_REQUIRED' => 'Nama periode belum diisi',
                    'TRAINING_PERIOD_NAME_TOO_LONG' => 'Nama periode terlalu panjang',
                    'TRAINING_PERIOD_START_DATE_REQUIRED', 'TRAINING_PERIOD_START_DATE_INVALID' => 'Tanggal mulai periode tidak valid',
                    'TRAINING_PERIOD_ACTIVE_INVALID' => 'Status periode tidak valid',
                    default => 'Periode akademik tidak dapat diproses',
                })
                ->body($exception->getMessage())
                ->send();
        } catch (Throwable $exception) {
            report($exception);

            Notification::make()
                ->danger()
                ->title('Periode akademik tidak dapat diproses')
                ->body('Terjadi kesalahan saat menyimpan data. Silakan coba lagi.')
                ->send();
        }
    }

    private static function periodOverlapRule(DatePicker $component): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($component): void {
            $user = auth()->user();

            if (! $user instanceof User || blank($value)) {
                return;
            }

            try {
                $start = Carbon::parse($value);
            } catch (Throwable) {
                return;
            }

            $end = $start->copy()->addMonthsNoOverflow(4)->subDay();
            $query = TrainingPeriod::query()
                ->where('tenant_id', $user->tenant_id)
                ->where('start_date', '<=', $end->toDateString())
                ->where('end_date', '>=', $start->toDateString())
                ->orderBy('start_date');
            $record = $component->getRecord();

            if ($record instanceof TrainingPeriod) {
                $query->whereKeyNot($record->getKey());
            }

            $overlap = $query->first();

            if (! $overlap instanceof TrainingPeriod) {
                return;
            }

            $fail(sprintf(
                'Tanggal mulai %s masih masuk ke periode "%s" (%s sampai %s). Pilih tanggal mulai setelah %s.',
                $start->format('d/m/Y'),
                $overlap->name,
                $overlap->start_date->format('d/m/Y'),
                $overlap->end_date->format('d/m/Y'),
                $overlap->end_date->copy()->addDay()->format('d/m/Y'),
            ));
        };
    }

    private static function canToggle(string $permission): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission($permission));
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageTrainingPeriods::route('/'),
        ];
    }
}
