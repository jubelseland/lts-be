<?php

namespace App\Filament\Lts\Resources\Entries\CompetitionEntries\Pages;

use App\Filament\Lts\Resources\Entries\CompetitionEntries\CompetitionEntryResource;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\TournamentTeam;
use App\Services\CompetitionEntryLifecycleService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateCompetitionEntry extends CreateRecord
{
    protected static string $resource = CompetitionEntryResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(CompetitionEntryLifecycleService::class)->createTeamDraft(
            Competition::query()->whereKey($data['competition_id'])->firstOrFail(),
            CompetitionCategory::query()->whereKey($data['competition_category_id'])->firstOrFail(),
            TournamentTeam::query()->whereKey($data['tournament_team_id'])->firstOrFail(),
            $data['admin_notes'] ?? null,
        );
    }
}
