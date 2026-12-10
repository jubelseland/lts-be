<?php

namespace App\Filament\Lts\Resources\Finance\Expenses\CompetitionExpenses\Schemas;

use App\Models\Competition;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class CompetitionExpenseForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('competition_id')->label('Kompetisi')->searchable()->required()
                ->options(fn (): array => Competition::query()
                    ->orderByDesc('created_at')->orderByDesc('id')->limit(5)->pluck('name', 'id')->all())
                ->getSearchResultsUsing(fn (string $search): array => Competition::query()
                    ->whereRaw('LOWER(name) LIKE ?', ['%' . Str::lower($search) . '%'])
                    ->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                ->getOptionLabelUsing(fn (?string $value): ?string => $value ? Competition::query()->whereKey($value)->value('name') : null),
            TextInput::make('description')->label('Keterangan')->required()->maxLength(180),
            TextInput::make('amount')->label('Nominal')->numeric()->integer()->minValue(1)->prefix('Rp')->required(),
            DatePicker::make('occurred_on')->label('Tanggal pengeluaran')->native(false)->default(today())->required(),
            TextInput::make('payee')->label('Penerima')->maxLength(180),
            TextInput::make('reference')->label('Referensi')->maxLength(180),
            Textarea::make('notes')->label('Catatan internal')->rows(3)->maxLength(10000)->columnSpanFull(),
        ]);
    }
}
