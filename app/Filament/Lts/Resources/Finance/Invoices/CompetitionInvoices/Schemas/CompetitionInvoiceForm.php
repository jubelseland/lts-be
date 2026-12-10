<?php

namespace App\Filament\Lts\Resources\Finance\Invoices\CompetitionInvoices\Schemas;

use App\Enums\CompetitionEntryStatus;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class CompetitionInvoiceForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('competition_id')->label('Kompetisi')->searchable()->live()->dehydrated(false)->required()
                    ->options(fn (): array => Competition::query()
                        ->orderByDesc('created_at')->orderByDesc('id')->limit(5)->pluck('name', 'id')->all())
                    ->getSearchResultsUsing(fn (string $search): array => Competition::query()
                        ->whereRaw('LOWER(name) LIKE ?', ['%' . Str::lower($search) . '%'])
                        ->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                    ->getOptionLabelUsing(fn (?string $value): ?string => $value ? Competition::query()->whereKey($value)->value('name') : null)
                    ->afterStateUpdated(fn (Set $set): mixed => [$set('competition_category_id', null), $set('competition_entry_id', null)]),
                Select::make('competition_category_id')->label('Kelompok usia')->searchable()->live()->dehydrated(false)->required()
                    ->disabled(fn (Get $get): bool => blank($get('competition_id')))
                    ->options(fn (Get $get): array => filled($get('competition_id'))
                        ? CompetitionCategory::query()
                            ->where('competition_id', $get('competition_id'))
                            ->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all()
                        : [])
                    ->getSearchResultsUsing(fn (Get $get, string $search): array => CompetitionCategory::query()
                        ->where('competition_id', $get('competition_id'))
                        ->whereRaw('LOWER(name) LIKE ?', ['%' . Str::lower($search) . '%'])
                        ->orderBy('sort_order')->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                    ->getOptionLabelUsing(fn (Get $get, ?string $value): ?string => $value
                        ? CompetitionCategory::query()->where('competition_id', $get('competition_id'))->whereKey($value)->value('name')
                        : null)
                    ->afterStateUpdated(fn (Set $set): mixed => $set('competition_entry_id', null)),
                Select::make('competition_entry_id')->label('Peserta disetujui')->searchable()->required()
                    ->disabled(fn (Get $get): bool => blank($get('competition_category_id')))
                    ->options(fn (Get $get): array => filled($get('competition_category_id'))
                        ? CompetitionEntry::query()
                            ->where('status', CompetitionEntryStatus::Approved->value)
                            ->whereDoesntHave('invoice')
                            ->whereHas('category', fn (Builder $query): Builder => $query
                                ->whereNotNull('registration_fee')->where('registration_fee', '>', 0))
                            ->where('competition_category_id', $get('competition_category_id'))
                            ->with(['tenant', 'tournamentTeam'])->orderBy('display_name')->limit(50)
                            ->get()->mapWithKeys(fn (CompetitionEntry $entry): array => [
                                $entry->getKey() => $entry->participantLabel(),
                            ])->all()
                        : [])
                    ->getSearchResultsUsing(fn (Get $get, string $search): array => CompetitionEntry::query()
                        ->where('status', CompetitionEntryStatus::Approved->value)
                        ->whereDoesntHave('invoice')
                        ->whereHas('category', fn ($query) => $query->whereNotNull('registration_fee')->where('registration_fee', '>', 0))
                        ->where('competition_category_id', $get('competition_category_id'))
                        ->where(fn ($query) => $query->whereRaw('LOWER(display_name) LIKE ?', ['%' . Str::lower($search) . '%'])
                            ->orWhereHas('tournamentTeam', fn ($teamQuery) => $teamQuery->whereRaw('LOWER(name) LIKE ?', ['%' . Str::lower($search) . '%']))
                            ->orWhereHas('tenant', fn ($tenantQuery) => $tenantQuery->whereRaw('LOWER(name) LIKE ?', ['%' . Str::lower($search) . '%'])))
                        ->with(['tenant', 'tournamentTeam'])->orderBy('display_name')->limit(50)
                        ->get()->mapWithKeys(fn (CompetitionEntry $entry): array => [
                            $entry->getKey() => $entry->participantLabel(),
                        ])->all())
                    ->getOptionLabelUsing(function (?string $value): ?string {
                        $entry = $value ? CompetitionEntry::query()->with(['tenant', 'tournamentTeam'])->find($value) : null;

                        return $entry?->participantLabel();
                    })
                    ->afterStateUpdated(function (Set $set, ?string $state): void {
                        $fee = $state ? CompetitionEntry::query()->with('category')->find($state)?->category?->registration_fee : null;
                        $set('amount', $fee);
                    }),
                TextInput::make('amount')->label('Nominal tagihan')->numeric()->integer()->minValue(1)->prefix('Rp')->required()
                    ->helperText('Nilai ini menjadi snapshot tagihan dan tidak mengikuti perubahan biaya kategori.'),
                DatePicker::make('due_at')->label('Jatuh tempo')->native(false),
                Textarea::make('notes')->label('Catatan internal')->rows(3)->maxLength(10000)->columnSpanFull(),
            ]);
    }
}
