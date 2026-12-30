<?php

namespace App\Filament\App\Pages;

use App\Enums\CompetitionStatus;
use App\Filament\Concerns\RequiresSubscriptionFeature;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\User;
use App\Support\TenantTimezone;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * First, second and third places won by the teams of the signed-in SSB in LTS competitions.
 */
class CompetitionTitles extends Page
{
    use RequiresSubscriptionFeature;

    private const array PODIUM_RELATIONS = [1 => 'champion', 2 => 'runnerUp', 3 => 'thirdPlace'];

    protected static ?string $slug = 'juara-kompetisi';

    protected static ?string $navigationLabel = 'Juara Kompetisi';

    protected static string | UnitEnum | null $navigationGroup = 'Kompetisi';

    protected static ?int $navigationSort = 4;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedStar;

    protected static ?string $title = 'Juara Kompetisi';

    protected ?string $subheading = 'Gelar yang diraih tim SSB Anda di kompetisi Liga TopSkor.';

    protected string $view = 'filament.app.pages.competition-titles';

    /**
     * The entry a title notification is about. Its competition's cards are listed first and its card is marked.
     */
    #[Url(as: 'tim')]
    public ?string $highlightedEntryId = null;

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return static::includedInPlan()
            && $user instanceof User
            && $user->is_active
            && $user->tenant_id !== null
            && ($user->hasRole('admin') || $user->hasPermission('tournament.view'));
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $titles = $this->titles();

        return [
            'placeCounts' => collect(array_keys(self::PODIUM_RELATIONS))
                ->mapWithKeys(fn (int $place): array => [$place => $titles->where('place', $place)->count()])
                ->all(),
            'titles' => $titles
                ->groupBy('competitionId')
                ->map(fn (Collection $competitionTitles): Collection => $competitionTitles->sortBy('place')->values())
                ->sortByDesc(fn (Collection $competitionTitles): bool => $competitionTitles->contains('entryId', $this->highlightedEntryId))
                ->flatten(1),
            'availableCompetitionsUrl' => AvailableCompetitions::canAccess() ? AvailableCompetitions::getUrl() : null,
        ];
    }

    /**
     * One row per podium place held by this SSB, newest finished age group first.
     *
     * @return Collection<int, array{place: int, entryId: string, competitionId: string, competitionName: string, competitionUrl: string|null, categoryName: string, teamName: string, finishedOn: string}>
     */
    private function titles(): Collection
    {
        $user = Filament::auth()->user();
        $tenantId = (string) $user?->getAttribute('tenant_id');
        $timezone = TenantTimezone::forUser($user);
        $ownEntry = fn (Builder $entry): Builder => $entry->where('tenant_id', $tenantId);

        return CompetitionCategory::query()
            ->whereNotNull('finished_at')
            ->whereHas('competition', fn (Builder $competition): Builder => $competition->where('status', '!=', CompetitionStatus::Cancelled->value))
            ->where(fn (Builder $podium): Builder => $podium
                ->whereHas('champion', $ownEntry)
                ->orWhereHas('runnerUp', $ownEntry)
                ->orWhereHas('thirdPlace', $ownEntry))
            ->with(['competition', 'champion.tournamentTeam', 'runnerUp.tournamentTeam', 'thirdPlace.tournamentTeam'])
            ->orderByDesc('finished_at')
            ->orderBy('sort_order')
            ->get()
            ->flatMap(fn (CompetitionCategory $category): array => collect(self::PODIUM_RELATIONS)
                ->map(fn (string $relation): ?CompetitionEntry => $category->getRelation($relation))
                ->filter(fn (?CompetitionEntry $entry): bool => $entry !== null && (string) $entry->tenant_id === $tenantId)
                ->map(fn (CompetitionEntry $entry, int $place): array => [
                    'place' => $place,
                    'entryId' => (string) $entry->getKey(),
                    'competitionId' => (string) $category->competition_id,
                    'competitionName' => $category->competition->name,
                    'competitionUrl' => $category->competition->status === CompetitionStatus::Draft
                        ? null
                        : route('public.competitions.show', ['competition' => $category->competition->slug, 'category' => $category->slug]),
                    'categoryName' => $category->name,
                    'teamName' => $entry->tournamentTeam?->name ?? $entry->display_name,
                    'finishedOn' => $category->finished_at->timezone($timezone)->locale('id')->translatedFormat('j F Y'),
                ])
                ->values()
                ->all());
    }
}
