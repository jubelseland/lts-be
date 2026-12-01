<?php

namespace App\Filament\Lts\Resources\Finance\Expenses\CompetitionExpenses\Pages;

use App\Filament\Lts\Resources\Finance\Expenses\CompetitionExpenses\CompetitionExpenseResource;
use App\Models\Competition;
use App\Models\LtsUser;
use App\Services\CompetitionFinanceService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateCompetitionExpense extends CreateRecord
{
    protected static string $resource = CompetitionExpenseResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $actor = auth('lts')->user();

        if (! $actor instanceof LtsUser) {
            throw ValidationException::withMessages(['actor' => 'Akun LTS aktif diperlukan untuk mencatat pengeluaran.']);
        }

        $competition = Competition::query()->whereKey($data['competition_id'])->firstOrFail();

        $expenseData = [
            'description' => (string) ($data['description'] ?? ''),
            'amount' => $data['amount'] ?? null,
            'occurred_on' => $data['occurred_on'] ?? null,
            'payee' => isset($data['payee']) ? (string) $data['payee'] : null,
            'reference' => isset($data['reference']) ? (string) $data['reference'] : null,
            'notes' => isset($data['notes']) ? (string) $data['notes'] : null,
        ];

        return app(CompetitionFinanceService::class)->recordExpense($competition, $expenseData, $actor);
    }
}
