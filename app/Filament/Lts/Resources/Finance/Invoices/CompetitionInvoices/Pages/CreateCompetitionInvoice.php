<?php

namespace App\Filament\Lts\Resources\Finance\Invoices\CompetitionInvoices\Pages;

use App\Filament\Lts\Resources\Finance\Invoices\CompetitionInvoices\CompetitionInvoiceResource;
use App\Models\CompetitionEntry;
use App\Models\LtsUser;
use App\Services\CompetitionFinanceService;
use Carbon\CarbonImmutable;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateCompetitionInvoice extends CreateRecord
{
    protected static string $resource = CompetitionInvoiceResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $actor = auth('lts')->user();

        if (! $actor instanceof LtsUser) {
            throw ValidationException::withMessages(['actor' => 'Akun LTS aktif diperlukan untuk menerbitkan tagihan.']);
        }

        return app(CompetitionFinanceService::class)->issueInvoice(
            CompetitionEntry::query()->whereKey($data['competition_entry_id'])->firstOrFail(),
            $actor,
            $data['amount'] ?? null,
            filled($data['due_at'] ?? null) ? CarbonImmutable::parse($data['due_at'])->endOfDay() : null,
            $data['notes'] ?? null,
        );
    }
}
