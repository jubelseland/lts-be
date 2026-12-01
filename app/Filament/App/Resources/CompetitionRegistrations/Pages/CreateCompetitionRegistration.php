<?php

namespace App\Filament\App\Resources\CompetitionRegistrations\Pages;

use App\Filament\App\Resources\CompetitionRegistrations\CompetitionRegistrationResource;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantCompetitionRegistrationService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateCompetitionRegistration extends CreateRecord
{
    protected static string $resource = CompetitionRegistrationResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $user = auth()->user();

        if (! $user instanceof User || $user->tenant_id === null) {
            throw ValidationException::withMessages(['registration' => 'Tenant tidak ditemukan.']);
        }

        $tenant = Tenant::query()->findOrFail($user->tenant_id);

        return app(TenantCompetitionRegistrationService::class)->register($tenant, [
            'competition_id' => $data['competition_id'],
            'competition_category_id' => $data['competition_category_id'],
            'tournament_team_id' => $data['tournament_team_id'],
            'notes' => $data['notes'] ?? null,
        ]);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Tim berhasil didaftarkan. Tagihan dibuat otomatis jika kompetisi menetapkan biaya.';
    }
}
