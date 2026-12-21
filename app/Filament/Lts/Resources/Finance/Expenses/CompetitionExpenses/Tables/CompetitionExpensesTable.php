<?php

namespace App\Filament\Lts\Resources\Finance\Expenses\CompetitionExpenses\Tables;

use App\Models\CompetitionExpense;
use App\Models\LtsUser;
use App\Services\CompetitionFinanceService;
use App\Support\RupiahFormatter;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class CompetitionExpensesTable
{
    public static function configure(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('competition.name')->label('Kompetisi')->searchable()->sortable()->wrap(),
            TextColumn::make('description')->label('Keterangan')->searchable()->wrap(),
            TextColumn::make('amount')->label('Nominal')->formatStateUsing(fn (int $state): string => RupiahFormatter::format($state))->sortable(),
            TextColumn::make('occurred_on')->label('Tanggal')->date('d M Y')->sortable(),
            TextColumn::make('payee')->label('Penerima')->searchable(['payee', 'reference'])->placeholder('—'),
            TextColumn::make('void_status')->label('Status')->state(fn (CompetitionExpense $record): string => $record->voided_at ? 'Dibatalkan' : 'Aktif')
                ->badge()->color(fn (CompetitionExpense $record): string => $record->voided_at ? 'gray' : 'success'),
        ])->filters([
            SelectFilter::make('competition')->label('Kompetisi')->relationship('competition', 'name')->searchable(),
        ])->recordActions([
            Action::make('voidExpense')->label('Batalkan pengeluaran')->color('danger')->schema([
                Textarea::make('reason')->label('Alasan pembatalan')->required()->minLength(3)->maxLength(10000),
            ])->requiresConfirmation()->visible(fn (CompetitionExpense $record): bool => $record->voided_at === null
                && auth('lts')->user()?->hasPermission('competition-finance.manage') === true)
                ->action(function (CompetitionExpense $record, array $data, CompetitionFinanceService $service, Component $livewire): void {
                    $actor = auth('lts')->user();

                    if (! $actor instanceof LtsUser) {
                        throw ValidationException::withMessages(['actor' => 'Akun LTS aktif diperlukan untuk membatalkan pengeluaran.']);
                    }

                    $service->voidExpense($record, $data['reason'], $actor);
                    Notification::make()->title('Pengeluaran dibatalkan')->warning()->send();
                    $livewire->dispatch('competition-expense-voided');
                }),
        ])->searchPlaceholder('Cari kompetisi, keterangan, penerima, referensi')
            ->defaultSort('occurred_on', 'desc')
            ->emptyStateHeading('Belum ada pengeluaran')
            ->emptyStateDescription('Catat biaya operasional kompetisi jika diperlukan.');
    }
}
