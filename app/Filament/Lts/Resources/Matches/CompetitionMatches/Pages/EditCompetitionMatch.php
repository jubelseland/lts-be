<?php

namespace App\Filament\Lts\Resources\Matches\CompetitionMatches\Pages;

use App\Enums\CompetitionMatchStatus;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\CompetitionMatchResource;
use App\Models\CompetitionCategory;
use App\Models\CompetitionGroup;
use App\Models\CompetitionMatch;
use App\Models\CompetitionRound;
use App\Models\LtsUser;
use App\Models\Venue;
use App\Services\CompetitionMatchService;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditCompetitionMatch extends EditRecord
{
    protected static string $resource = CompetitionMatchResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        if (! $this->record instanceof CompetitionMatch) {
            return $data;
        }

        $data['competition_id'] = $this->record->category()->value('competition_id');
        $data['context_type'] = $this->record->competition_group_id !== null ? 'group'
            : ($this->record->competition_round_id !== null ? 'round' : 'standalone');

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! $record instanceof CompetitionMatch) {
            throw ValidationException::withMessages(['match' => 'Jenis pertandingan tidak valid.']);
        }
        $actor = auth('lts')->user();
        if (! $actor instanceof LtsUser) {
            throw ValidationException::withMessages(['actor' => 'Pengguna LTS tidak valid.']);
        }
        $group = ($data['context_type'] ?? null) === 'group'
            ? CompetitionGroup::query()->whereKey($data['competition_group_id'])->firstOrFail()
            : null;
        $round = ($data['context_type'] ?? null) === 'round'
            ? CompetitionRound::query()->whereKey($data['competition_round_id'])->firstOrFail()
            : null;

        return app(CompetitionMatchService::class)->updateDraft(
            $record,
            CompetitionCategory::query()->whereKey($data['competition_category_id'])->firstOrFail(),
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

    protected function getFormActions(): array
    {
        return $this->record instanceof CompetitionMatch && $this->record->status === CompetitionMatchStatus::Draft
            ? parent::getFormActions()
            : [];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('deleteDraft')->label('Hapus draf')->color('danger')->requiresConfirmation()
                ->visible(fn (CompetitionMatch $record): bool => $record->status === CompetitionMatchStatus::Draft && CompetitionMatchResource::canCreate())
                ->action(function (CompetitionMatch $record, CompetitionMatchService $service): void {
                    $actor = auth('lts')->user();
                    abort_unless($actor instanceof LtsUser, 403);
                    $service->deleteDraft($record, $actor);
                    $this->redirect(CompetitionMatchResource::getUrl('index'));
                }),
        ];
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
