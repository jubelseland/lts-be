<?php

namespace App\Filament\App\Resources\PromotionRuns;

use App\Filament\App\Resources\TenantResource;
use App\Models\PromotionRun;
use App\Models\Squad;
use App\Models\Student;
use App\Support\TenantTimezone;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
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

    protected static array $formFields = ['effective_date' => 'date', 'promoted_count' => 'number', 'summary' => 'textarea'];

    protected static array $tableFields = ['effective_date' => 'date', 'promoted_count' => 'text'];

    protected static array $filters = [];

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->orderByDesc('promotion_runs.effective_date')
            ->orderByDesc('promotion_runs.created_at')
            ->orderByDesc('promotion_runs.id');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    /** @return array<int, Component> */
    public static function previewFormComponents(): array
    {
        return [
            Section::make('Cara kerja preview')
                ->description('Preview hanya membaca data aktif dan tidak memindahkan siswa atau menyimpan kenaikan.')
                ->schema([
                    Placeholder::make('preview_effective_date')
                        ->label('Tanggal Mulai Masuk')
                        ->content('Transfer Pemain hanya digunakan saat kenaikan benar-benar dijalankan. Kenaikan otomatis normal berlaku setiap 1 Januari.'),
                ])
                ->columnSpanFull(),
            static::overridesRepeater(),
        ];
    }

    /** @return array<int, Component> */
    public static function executeFormComponents(): array
    {
        return [
            static::effectiveDateField(),
            static::overridesRepeater(),
        ];
    }

    private static function effectiveDateField(): DatePicker
    {
        return DatePicker::make('effective_date')
            ->label('Mulai berlaku pada')
            ->default(fn (): string => TenantTimezone::todayForUser(auth()->user())->startOfYear()->toDateString())
            ->required()
            ->helperText('Tanggal saat perpindahan mulai berlaku. Kenaikan tahunan normal menggunakan 1 Januari.');
    }

    private static function overridesRepeater(): Repeater
    {
        return Repeater::make('overrides')
            ->label('Penyesuaian tim tujuan (opsional)')
            ->helperText('Kosongkan jika semua siswa mengikuti Jalur Kenaikan Tim. Gunakan hanya untuk menentukan tujuan khusus per siswa.')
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
                    ->label('Tim tujuan')
                    ->options(fn (): array => static::squadOptions())
                    ->searchable()
                    ->required(),
            ])
            ->columns(2)
            ->default([]);
    }

    /** @return array<string, string> */
    public static function squadOptions(): array
    {
        return Squad::query()
            ->where('tenant_id', auth()->user()?->tenant_id)
            ->with('ageClass')
            ->orderBy('name')
            ->get()
            ->mapWithKeys(function (Squad $squad): array {
                $ageLabel = $squad->ageClass?->age === null
                    ? 'Age Class belum diatur'
                    : 'U-' . $squad->ageClass->age;

                return [$squad->id => $squad->name . ' (' . $ageLabel . ')'];
            })
            ->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManagePromotionRuns::route('/'),
        ];
    }
}
