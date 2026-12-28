<?php

namespace App\Filament\Concerns;

use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Filament\Lts\Pages\CompetitionBracket;
use App\Filament\Lts\Pages\CompetitionLeague;
use App\Filament\Lts\Resources\Competitions\CompetitionResource;
use App\Models\Competition;
use App\Services\CompetitionLifecycleService;
use App\Support\CompetitionStartReadiness;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Lets an LTS page move the competition it is showing to the next status.
 */
trait AdvancesCompetitionStatus
{
    abstract public function statusCompetition(): ?Competition;

    /** A direct knockout CUP becomes Berjalan by itself once the last bracket is locked. */
    public function startsByLockingBrackets(Competition $competition): bool
    {
        return $competition->type === CompetitionType::Tournament
            && $competition->status === CompetitionStatus::Registration
            && ! $competition->categories()->where('is_active', true)->where('uses_group_stage', true)->exists();
    }

    /** The age group open on this page, when the page is where the given preparation task is done. */
    public function openStartTaskCategoryId(string $task): ?string
    {
        return null;
    }

    /**
     * What the status card shows while a competition is still open for registration.
     *
     * @return array{title: ?string, message: string, hint: ?string, button: ?array{label: string, url: string}}
     */
    public function startOverview(Competition $competition): array
    {
        $categories = app(CompetitionStartReadiness::class)->categories($competition);

        if ($categories->isEmpty()) {
            return ['title' => null, 'message' => 'Belum ada kelompok usia dengan minimal 2 tim disetujui.', 'hint' => null, 'button' => null];
        }

        $autoStarts = $this->startsByLockingBrackets($competition);
        $pending = $categories->filter(fn (array $item): bool => $item['task'] !== null)->values();
        $onlyLeagues = $competition->type === CompetitionType::League;
        $title = ($categories->count() - $pending->count()) . ' dari ' . $categories->count() . ' kelompok usia '
            . match (true) {
                $autoStarts => 'sudah dikunci',
                $onlyLeagues => 'sudah punya jadwal',
                default => 'siap dimulai',
            };

        if ($pending->isEmpty()) {
            $lifecycle = app(CompetitionLifecycleService::class);
            $blocker = $lifecycle->pendingEntriesBlocker($competition) ?? $lifecycle->pendingRosterBlocker($competition);

            return [
                'title' => $title,
                'message' => $blocker ?? ($autoStarts ? 'Semua bagan sudah dikunci. Kompetisi siap dimulai.' : 'Semua kelompok usia siap. Kompetisi bisa dimulai.'),
                'hint' => null,
                'button' => null,
            ];
        }

        $verbs = [
            CompetitionStartReadiness::CREATE_BRACKET => 'Buat bagan',
            CompetitionStartReadiness::LOCK_BRACKET => 'Kunci bagan',
            CompetitionStartReadiness::CREATE_GROUPS => 'Buat grup',
            CompetitionStartReadiness::CREATE_SCHEDULE => 'Buat jadwal',
        ];
        $list = $pending
            ->map(fn (array $item): string => $item['category']->ageGroup->name . ' (' . Str::lower($verbs[$item['task']]) . ')')
            ->implode(', ');
        $open = $pending->first(fn (array $item): bool => $item['category']->getKey() === $this->openStartTaskCategoryId($item['task']));
        $next = $pending->first();
        $isBracketTask = in_array($next['task'], [CompetitionStartReadiness::CREATE_BRACKET, CompetitionStartReadiness::LOCK_BRACKET], true);
        $page = $isBracketTask ? CompetitionBracket::class : CompetitionLeague::class;

        return [
            'title' => $title,
            'message' => 'Belum: ' . $list . '. ' . ($autoStarts
                ? 'Kompetisi otomatis Berjalan setelah semuanya dikunci.'
                : 'Tombol Lanjut ke Berjalan muncul setelah semuanya siap.'),
            'hint' => $open === null ? null : ($open['task'] === CompetitionStartReadiness::CREATE_BRACKET ? 'Buat lalu kunci bagan' : $verbs[$open['task']])
                . ' ' . $open['category']->ageGroup->name . ' di bawah.',
            'button' => $open !== null || ! CompetitionResource::canEdit($competition) ? null : [
                'label' => $verbs[$next['task']] . ' ' . $next['category']->ageGroup->name,
                'url' => $page::getUrl(['category' => $next['category']->getKey()], panel: 'lts'),
            ],
        ];
    }

    public function advanceCompetitionStatusAction(): Action
    {
        return Action::make('advanceCompetitionStatus')
            ->label(fn (): string => 'Lanjut ke ' . $this->statusCompetition()?->status->nextStep()?->getLabel())
            ->icon(Heroicon::OutlinedArrowRight)
            ->iconPosition('after')
            ->visible(function (): bool {
                $competition = $this->statusCompetition();

                return $competition !== null
                    && $competition->status->nextStep() !== null
                    && ($competition->status !== CompetitionStatus::Registration || $this->everyAgeGroupIsReady($competition))
                    && CompetitionResource::canEdit($competition);
            })
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedExclamationTriangle)
            ->modalIconColor('warning')
            ->modalHeading(fn (): string => 'Lanjut ke ' . $this->statusCompetition()?->status->nextStep()?->getLabel() . '?')
            ->modalDescription(fn (): string => 'Status ' . $this->statusCompetition()?->name . ' berubah untuk semua kelompok usia dan tidak dapat dikembalikan ke tahap sebelumnya.')
            ->modalSubmitActionLabel('Ya, lanjutkan')
            ->modalCancelActionLabel('Kembali')
            ->action(function (CompetitionLifecycleService $lifecycle): void {
                $competition = $this->statusCompetition();
                $next = $competition?->status->nextStep();

                if ($competition === null || $next === null) {
                    return;
                }

                abort_unless(CompetitionResource::canEdit($competition), 403);

                try {
                    $updated = $lifecycle->transition($competition, $next);
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->title('Status belum bisa diubah')
                        ->body((string) collect($exception->errors())->flatten()->first())
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title('Status kompetisi diubah menjadi ' . $updated->status->getLabel())
                    ->success()
                    ->send();
            });
    }

    private function everyAgeGroupIsReady(Competition $competition): bool
    {
        $categories = app(CompetitionStartReadiness::class)->categories($competition);

        return $categories->isNotEmpty() && $categories->whereNotNull('task')->isEmpty();
    }
}
