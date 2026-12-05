<?php

namespace App\Filament\Lts\Resources\Competitions\Schemas;

use App\Enums\CompetitionType;
use App\Models\Competition;
use App\Models\LtsZone;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class CompetitionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Detail kompetisi')
                    ->description('Atur nama, jenis, musim, dan periode pelaksanaan kompetisi.')
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('name')->label('Nama kompetisi')->required()->maxLength(200),
                        TextInput::make('season_label')->label('Musim / tahun')->maxLength(80),
                        Select::make('type')->label('Jenis kompetisi')->options([
                            CompetitionType::Tournament->value => 'CUP',
                            CompetitionType::League->value => 'Liga',
                        ])->required(),
                        DatePicker::make('starts_on')->label('Tanggal mulai')->native(false),
                        DatePicker::make('ends_on')->label('Tanggal selesai')->native(false)
                            ->rules(fn (Get $get): array => filled($get('starts_on')) ? ['after_or_equal:starts_on'] : []),
                        RichEditor::make('description')->label('Deskripsi')->columnSpanFull(),
                    ])
                    ->columns(['default' => 1, 'lg' => 2]),
                Section::make('Cakupan kompetisi')
                    ->description('Pilih satu Zona Kompetisi / Zona LTS. Wilayah LTS akan mengikuti zona yang dipilih secara otomatis.')
                    ->columnSpanFull()
                    ->schema([
                        Select::make('lts_zone_id')
                            ->label('Zona Kompetisi / Zona LTS')
                            ->relationship(
                                'zone',
                                'name',
                                modifyQueryUsing: function (Builder $query, Get $get, ?Competition $record): Builder {
                                    $selectedZoneId = $get('lts_zone_id') ?? $record?->lts_zone_id;

                                    return $query
                                        ->with('region')
                                        ->where(function (Builder $query) use ($selectedZoneId): void {
                                            $query->where('is_active', true);

                                            if (filled($selectedZoneId)) {
                                                $query->orWhereKey($selectedZoneId);
                                            }
                                        })
                                        ->orderBy('name');
                                },
                            )
                            ->searchable()
                            ->preload()
                            ->getOptionLabelFromRecordUsing(fn (LtsZone $record): string => $record->region?->name
                                ? "{$record->name} — {$record->region->name}"
                                : $record->name)
                            ->helperText('Kompetisi akan mencakup seluruh wilayah yang terdaftar pada zona ini.'),
                    ])
                    ->columns(1),
            ]);
    }
}
