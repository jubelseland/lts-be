<?php

namespace App\Filament\Lts\Resources\TenantApplications\Pages;

use App\Filament\Lts\Resources\TenantApplications\TenantApplicationResource;
use App\Models\TenantApplication;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class ListTenantApplications extends ListRecords
{
    protected static string $resource = TenantApplicationResource::class;

    public function headerWidgets(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.lts.resources.tenant-applications.summary')
                ->viewData(fn (): array => ['summary' => $this->applicationSummary()])
                ->columnSpanFull(),
        ]);
    }

    /** @return array{total: string, pending: string, approved: string, rejected: string} */
    private function applicationSummary(): array
    {
        $summary = TenantApplication::query()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending', [TenantApplication::STATUS_PENDING])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as approved', [TenantApplication::STATUS_APPROVED])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as rejected', [TenantApplication::STATUS_REJECTED])
            ->first();

        return [
            'total' => $this->formatCount($summary?->total),
            'pending' => $this->formatCount($summary?->pending),
            'approved' => $this->formatCount($summary?->approved),
            'rejected' => $this->formatCount($summary?->rejected),
        ];
    }

    private function formatCount(mixed $count): string
    {
        return number_format((int) $count, 0, ',', '.');
    }
}
