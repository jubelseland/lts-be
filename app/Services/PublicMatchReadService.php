<?php

namespace App\Services;

use App\Enums\CompetitionMatchStatus;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionMatch;
use App\Support\TenantTimezone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use Illuminate\Validation\Rule;

class PublicMatchReadService
{
    /** @return array{matches: LengthAwarePaginator<int, CompetitionMatch>, competition: Competition|null, competitions: Collection<int, Competition>, categories: Collection<int, CompetitionCategory>, filters: array<string, mixed>, filterErrors: MessageBag, enteredDateTo: string|null} */
    public function index(Request $request): array
    {
        $publicStatuses = array_values(array_map(
            fn (CompetitionMatchStatus $status): string => $status->value,
            array_filter(CompetitionMatchStatus::cases(), fn (CompetitionMatchStatus $status): bool => $status !== CompetitionMatchStatus::Draft),
        ));

        $validator = Validator::make($request->query(), [
            'status' => ['nullable', 'string', Rule::in($publicStatuses)],
            'competition' => ['nullable', 'string', 'max:200'],
            'category' => ['nullable', 'uuid'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ], [
            'date' => 'Isi tanggal yang valid. Filter tanggal ini belum dipakai.',
            'date_to.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai. Tanggal selesai belum dipakai sebagai filter.',
        ]);

        if ($request->expectsJson()) {
            $validator->validate();
        }

        $filterErrors = $validator->errors();
        $filters = Arr::only($validator->valid(), ['status', 'competition', 'category', 'date_from', 'date_to']);
        $enteredDateTo = $request->query('date_to');

        $competition = null;
        $competitions = Competition::query()->publiclyVisible()->orderBy('name')->get(['id', 'name', 'slug']);
        $categories = CompetitionCategory::query()->whereKey([])->get();

        $query = CompetitionMatch::query()
            ->publiclyVisible()
            ->with([
                'category.competition', 'group', 'round',
                'homeEntry.tenant', 'homeEntry.tournamentTeam',
                'awayEntry.tenant', 'awayEntry.tournamentTeam',
                'homeSourceMatch', 'awaySourceMatch', 'venue', 'result',
            ]);

        if (filled($filters['competition'] ?? null)) {
            $competition = Competition::query()
                ->publiclyVisible()
                ->where('slug', $filters['competition'])
                ->firstOrFail();

            $query->whereHas('category', fn (Builder $categoryQuery): Builder => $categoryQuery->where('competition_id', $competition->getKey()));
            $categories = $competition->categories()->orderBy('sort_order')->orderBy('name')->get();
        }

        if (filled($filters['category'] ?? null)) {
            $category = $categories->firstWhere('id', $filters['category']);

            if ($category === null) {
                abort(404);
            }

            $query->where('competition_category_id', $category->getKey());
        }

        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }

        if (filled($filters['date_from'] ?? null)) {
            $query->where('kickoff_at', '>=', TenantTimezone::utcBounds($filters['date_from'], null, TenantTimezone::DEFAULT)['from']);
        }

        if (filled($filters['date_to'] ?? null)) {
            $query->where('kickoff_at', '<=', TenantTimezone::utcBounds(null, $filters['date_to'], TenantTimezone::DEFAULT)['until']);
        }

        return [
            'matches' => $query
                ->orderByRaw('CASE WHEN kickoff_at IS NULL THEN 1 ELSE 0 END')
                ->orderBy('kickoff_at')
                ->orderBy('match_number')
                ->paginate(15)
                ->withQueryString(),
            'competition' => $competition,
            'competitions' => $competitions,
            'categories' => $categories,
            'filters' => $filters,
            'filterErrors' => $filterErrors,
            'enteredDateTo' => is_string($enteredDateTo) ? $enteredDateTo : null,
        ];
    }

    public function publicMatch(CompetitionMatch $match): CompetitionMatch
    {
        return CompetitionMatch::query()
            ->publiclyVisible()
            ->with([
                'category.competition.region', 'category.competition.zone.region', 'group', 'round',
                'homeEntry.tenant', 'awayEntry.tenant', 'homeSourceMatch', 'awaySourceMatch',
                'venue', 'result',
            ])
            ->findOrFail($match->getKey());
    }
}
