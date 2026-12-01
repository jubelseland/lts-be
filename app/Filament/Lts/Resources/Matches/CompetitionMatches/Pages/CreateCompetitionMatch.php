<?php

namespace App\Filament\Lts\Resources\Matches\CompetitionMatches\Pages;

use App\Filament\Lts\Resources\Matches\CompetitionMatches\CompetitionMatchResource;
use App\Models\CompetitionCategory;
use App\Models\CompetitionGroup;
use App\Models\CompetitionRound;
use App\Models\LtsUser;
use App\Models\Venue;
use App\Services\CompetitionMatchService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateCompetitionMatch extends CreateRecord
{
    protected static string $resource = CompetitionMatchResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $actor = auth('lts')->user();
        if (! $actor instanceof LtsUser) {
            throw ValidationException::withMessages(['actor' => 'Pengguna LTS tidak valid.']);
        }

        $category = CompetitionCategory::query()->whereKey($data['competition_category_id'])->firstOrFail();
        $group = ($data['context_type'] ?? null) === 'group'
            ? CompetitionGroup::query()->whereKey($data['competition_group_id'])->firstOrFail()
            : null;
        $round = ($data['context_type'] ?? null) === 'round'
            ? CompetitionRound::query()->whereKey($data['competition_round_id'])->firstOrFail()
            : null;

        return app(CompetitionMatchService::class)->createDraft(
            $category,
            (int) $data['match_number'],
            $group,
            $round,
            self::slot($data, 'home'),
            self::slot($data, 'away'),
            $actor,
            $data['kickoff_at'] ?? null,
            filled($data['venue_id'] ?? null) ? Venue::query()->whereKey($data['venue_id'])->firstOrFail() : null,
            isset($data['matchday']) ? (int) $data['matchday'] : null,
            $data['notes'] ?? null,
        );
    }

    /** @param array<string, mixed> $data
     * @return array{source_type: string, entry_id?: string|null, source_match_id?: string|null}
     */
    private static function slot(array $data, string $side): array
    {
        return [
            'source_type' => (string) ($data["{$side}_source_type"] ?? 'direct'),
            'entry_id' => $data["{$side}_entry_id"] ?? null,
            'source_match_id' => $data["{$side}_source_match_id"] ?? null,
        ];
    }
}
