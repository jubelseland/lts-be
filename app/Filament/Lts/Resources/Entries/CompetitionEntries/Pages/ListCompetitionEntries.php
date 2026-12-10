<?php

namespace App\Filament\Lts\Resources\Entries\CompetitionEntries\Pages;

use App\Filament\Lts\Resources\Entries\CompetitionEntries\CompetitionEntryResource;
use App\Filament\Lts\Resources\Entries\CompetitionEntries\Widgets\CompetitionEntryInvoiceSummaryStats;
use App\Filament\Lts\Resources\Entries\CompetitionEntries\Widgets\CompetitionEntrySummaryStats;
use App\Filament\Lts\Resources\Finance\Invoices\CompetitionInvoices\CompetitionInvoiceResource;
use App\Filament\Lts\Resources\Finance\Invoices\CompetitionInvoices\Schemas\CompetitionInvoiceForm;
use App\Models\CompetitionEntry;
use App\Models\LtsUser;
use App\Services\CompetitionFinanceService;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

class ListCompetitionEntries extends ListRecords
{
    use ExposesTableToWidgets;

    protected static string $resource = CompetitionEntryResource::class;

    /** @return array<class-string> */
    protected function getHeaderWidgets(): array
    {
        return [];
    }

    /** @return array<class-string> */
    public function getTableSummaryWidgets(): array
    {
        $widgets = [CompetitionEntrySummaryStats::class];
        $user = auth('lts')->user();

        if ($user instanceof LtsUser && $user->is_active && $user->hasAnyPermission('competition-finance.view', 'competition-finance.manage')) {
            $widgets[] = CompetitionEntryInvoiceSummaryStats::class;
        }

        return $widgets;
    }

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('createInvoice')
                ->label('Buat Tagihan')
                ->icon(Heroicon::OutlinedPlus)
                ->visible(fn (): bool => CompetitionInvoiceResource::canCreate())
                ->schema(fn (Schema $schema): Schema => CompetitionInvoiceForm::configure($schema))
                ->action(function (array $data, CompetitionFinanceService $service): void {
                    $actor = auth('lts')->user();

                    if (! $actor instanceof LtsUser) {
                        throw ValidationException::withMessages(['actor' => 'Akun LTS aktif diperlukan untuk menerbitkan tagihan.']);
                    }

                    $service->issueInvoice(
                        CompetitionEntry::query()->whereKey($data['competition_entry_id'])->firstOrFail(),
                        $actor,
                        $data['amount'] ?? null,
                        filled($data['due_at'] ?? null) ? CarbonImmutable::parse($data['due_at'])->endOfDay() : null,
                        $data['notes'] ?? null,
                    );

                    Notification::make()->title('Tagihan dibuat')->success()->send();
                    $this->dispatch('competition-payment-proof-reviewed');
                }),
        ];
    }
}
