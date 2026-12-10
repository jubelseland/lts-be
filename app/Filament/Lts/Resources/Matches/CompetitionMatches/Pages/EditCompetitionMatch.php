<?php

namespace App\Filament\Lts\Resources\Matches\CompetitionMatches\Pages;

use App\Enums\CompetitionMatchStatus;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\Actions\CompetitionMatchLifecycleActions;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\CompetitionMatchResource;
use App\Models\CompetitionCategory;
use App\Models\CompetitionGroup;
use App\Models\CompetitionMatch;
use App\Models\CompetitionRound;
use App\Models\LtsUser;
use App\Models\Venue;
use App\Services\CompetitionMatchService;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditCompetitionMatch extends EditRecord
{
    protected static string $resource = CompetitionMatchResource::class;

    /**
     * Setelah draf dijadwalkan atau dibatalkan, request Livewire susulan dari halaman yang sama
     * tidak boleh dijawab 403; perubahan sudah tersimpan dan penyimpanan form tetap ditolak.
     */
    public function hydrate(): void
    {
        if ($this->record instanceof CompetitionMatch && $this->hasLeftDraft($this->record)) {
            return;
        }

        parent::hydrate();
    }

    private function hasLeftDraft(Model $record): bool
    {
        return $record instanceof CompetitionMatch
            && $record->status !== CompetitionMatchStatus::Draft
            && CompetitionMatchResource::canView($record);
    }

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

    public function getSubheading(): ?string
    {
        if (! $this->record instanceof CompetitionMatch) {
            return null;
        }

        return 'Pertandingan #' . $this->record->match_number . ' · Status: ' . $this->record->status->getLabel()
            . '. Simpan perubahan dahulu sebelum menjadwalkan atau mengubah status.';
    }

    protected function getHeaderActions(): array
    {
        $toOperations = fn (): mixed => $this->redirect(CompetitionMatchResource::getUrl('operations', ['record' => $this->record]));

        return [
            CompetitionMatchLifecycleActions::schedule(iconOnly: false, afterSuccess: $toOperations),
            ActionGroup::make([
                CompetitionMatchLifecycleActions::changeStatus(afterSuccess: $toOperations),
                CompetitionMatchLifecycleActions::deleteDraft(iconOnly: false, afterSuccess: fn (): mixed => $this->redirect(CompetitionMatchResource::getUrl('index'))),
            ])->label('Aksi lainnya')->icon(Heroicon::OutlinedEllipsisVertical)->button()->color('gray'),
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
