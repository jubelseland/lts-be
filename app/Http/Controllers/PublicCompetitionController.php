<?php

namespace App\Http\Controllers;

use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionType;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Services\PublicCompetitionReadService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PublicCompetitionController extends Controller
{
    public function index(PublicCompetitionReadService $read): View
    {
        return view('competitions.index', [
            'competitions' => $read->competitions(),
            'metaTitle' => 'Kompetisi Liga TopSkor',
            'metaDescription' => 'Jadwal, hasil, klasemen, dan peserta kompetisi Liga TopSkor.',
            'canonicalUrl' => route('public.competitions.index'),
        ]);
    }

    public function show(Competition $competition, Request $request, PublicCompetitionReadService $read): View
    {
        $data = $this->context($competition, $request, $read, 'overview');
        $data['entries'] = $data['category'] ? $read->approvedEntries($data['category'], 8) : collect();
        $data['matches'] = $data['category'] ? $read->matchPreview($data['category'], 6) : collect();

        return view('competitions.show', $data);
    }

    public function matches(Competition $competition, Request $request, PublicCompetitionReadService $read): View
    {
        $data = $this->context($competition, $request, $read, 'matches');
        $allowedStatuses = array_values(array_map(
            fn (CompetitionMatchStatus $status): string => $status->value,
            array_filter(CompetitionMatchStatus::cases(), fn (CompetitionMatchStatus $status): bool => $status !== CompetitionMatchStatus::Draft),
        ));
        $filters = Validator::make($request->query(), [
            'status' => ['nullable', 'string', Rule::in($allowedStatuses)],
        ])->validate();
        $data['matches'] = $data['category'] ? $read->matches($data['category'], $filters['status'] ?? null) : null;

        return view('competitions.show', $data);
    }

    public function results(Competition $competition, Request $request, PublicCompetitionReadService $read): View
    {
        $data = $this->context($competition, $request, $read, 'results');
        $data['matches'] = $data['category'] ? $read->results($data['category']) : null;

        return view('competitions.show', $data);
    }

    public function standings(Competition $competition, Request $request, PublicCompetitionReadService $read): View
    {
        $data = $this->context($competition, $request, $read, 'standings');

        if ($data['competition']->type === CompetitionType::Friendly) {
            abort(404);
        }

        $groupId = $request->query('group');

        if ($groupId !== null && (! is_string($groupId) || ! preg_match('/^[0-9a-f-]{36}$/i', $groupId))) {
            abort(404);
        }

        $data['groups'] = $data['category'] ? $read->groups($data['category']) : collect();
        $data['groupStandings'] = $data['category'] ? $read->groupStandings($data['category'], $groupId) : collect();
        $data['standings'] = $data['category'] && $data['groups']->isEmpty() ? $read->standings($data['category']) : null;
        $data['selectedGroupId'] = $groupId;
        $data['canonicalUrl'] = $this->canonicalUrl('public.competitions.standings', $data['competition'], $data['category'], $groupId);

        return view('competitions.show', $data);
    }

    public function topScorers(Competition $competition, Request $request, PublicCompetitionReadService $read): View
    {
        $data = $this->context($competition, $request, $read, 'top-scorers');
        $data['topScorers'] = $data['category'] ? $read->topScorers($data['category']) : null;

        return view('competitions.show', $data);
    }

    public function teams(Competition $competition, Request $request, PublicCompetitionReadService $read): View
    {
        $data = $this->context($competition, $request, $read, 'teams');
        $data['entries'] = $data['category'] ? $read->approvedEntriesPage($data['category']) : null;

        return view('competitions.show', $data);
    }

    /** @return array<string, mixed> */
    private function context(Competition $competition, Request $request, PublicCompetitionReadService $read, string $activeTab): array
    {
        $selection = Validator::make($request->query(), [
            'category' => ['nullable', 'string', 'max:120'],
        ])->validate();
        $competition = $read->publicCompetition($competition);
        $categories = $read->categories($competition);
        $category = $read->selectedCategory($competition, $selection['category'] ?? null, $categories);
        $routeName = match ($activeTab) {
            'matches' => 'public.competitions.matches',
            'results' => 'public.competitions.results',
            'standings' => 'public.competitions.standings',
            'top-scorers' => 'public.competitions.top-scorers',
            'teams' => 'public.competitions.teams',
            default => 'public.competitions.show',
        };
        $title = match ($activeTab) {
            'matches' => 'Jadwal Pertandingan',
            'results' => 'Hasil Pertandingan',
            'standings' => 'Klasemen',
            'top-scorers' => 'Top Skor',
            'teams' => 'Peserta',
            default => 'Info Kompetisi',
        };
        $canonicalUrl = $this->canonicalUrl($routeName, $competition, $category);

        return [
            'competition' => $competition,
            'categories' => $categories,
            'category' => $category,
            'activeTab' => $activeTab,
            'metaTitle' => $title . ' — ' . $competition->name . ' | Liga TopSkor',
            'metaDescription' => filled($competition->description)
                ? str($competition->description)->stripTags()->squish()->limit(160)->toString()
                : $title . ' ' . $competition->name . ' di Liga TopSkor.',
            'canonicalUrl' => $canonicalUrl,
        ];
    }

    private function canonicalUrl(string $routeName, Competition $competition, ?CompetitionCategory $category, ?string $groupId = null): string
    {
        $query = [];
        if ($category !== null) {
            $query['category'] = $category->slug;
        }
        if ($groupId !== null) {
            $query['group'] = $groupId;
        }

        $url = route($routeName, ['competition' => $competition->slug]);

        return $query === [] ? $url : $url . '?' . http_build_query($query);
    }
}
