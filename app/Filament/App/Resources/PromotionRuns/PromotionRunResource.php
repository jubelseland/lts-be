<?php

namespace App\Filament\App\Resources\PromotionRuns;

use App\Filament\App\Resources\TenantResource;
use App\Models\PromotionRun;
use App\Models\Squad;
use App\Models\Student;
use App\Support\TenantTimezone;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class PromotionRunResource extends TenantResource
{
    protected static ?string $model = PromotionRun::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Latihan';

    protected static ?string $navigationLabel = 'Kenaikan Tahunan';

    protected static ?string $modelLabel = 'Kenaikan Tahunan';

    protected static ?string $pluralModelLabel = 'Kenaikan Tahunan';

    protected static string $viewPermission = 'promotion.view';

    protected static array $formFields = ['effective_date' => 'date', 'idempotency_key' => 'text', 'promoted_count' => 'number', 'summary' => 'textarea'];

    protected static array $tableFields = ['effective_date' => 'date', 'promoted_count' => 'text'];

    protected static array $filters = [];

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    /** @return array<int, Component> */
    public static function previewFormComponents(): array
    {
        return [
            static::effectiveDateField(),
            static::overridesRepeater(),
        ];
    }

    /** @return array<int, Component> */
    public static function executeFormComponents(): array
    {
        return [
            static::effectiveDateField(),
            TextInput::make('idempotency_key')->label('Idempotency key')->required()->maxLength(120),
            static::overridesRepeater(),
        ];
    }

    private static function effectiveDateField(): DatePicker
    {
        return DatePicker::make('effective_date')
            ->label('Tanggal efektif kenaikan')
            ->default(fn (): string => TenantTimezone::todayForUser(auth()->user())->startOfYear()->toDateString())
            ->required()
            ->helperText('Kenaikan tahunan normal menggunakan tanggal 1 Januari.');
    }

    private static function overridesRepeater(): Repeater
    {
        return Repeater::make('overrides')
            ->label('Override tujuan (opsional)')
            ->schema([
                Select::make('student_id')
                    ->label('Siswa')
                    ->options(fn (): array => Student::query()
                        ->where('tenant_id', auth()->user()?->tenant_id)
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->required(),
                Select::make('squad_id')
                    ->label('Squad tujuan')
                    ->options(fn (): array => Squad::query()
                        ->where('tenant_id', auth()->user()?->tenant_id)
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->required(),
            ])
            ->columns(2)
            ->default([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManagePromotionRuns::route('/'),
        ];
    }
}
