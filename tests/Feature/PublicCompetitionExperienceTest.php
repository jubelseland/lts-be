<?php

use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionGroup;
use App\Models\CompetitionMatch;
use App\Models\CompetitionRoster;
use App\Models\Student;
use App\Models\StudentDocument;
use App\Models\TournamentTeam;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function publicExperienceCompetition(string $name, CompetitionStatus $status = CompetitionStatus::Active): Competition
{
    $competition = Competition::factory()->create(['name' => $name, 'type' => CompetitionType::League]);
    DB::table('competitions')->where('id', $competition->getKey())->update(['status' => $status->value]);

    return $competition->refresh();
}

function publicExperienceCategory(Competition $competition, string $name, string $slug, bool $active = true): CompetitionCategory
{
    return CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => CompetitionAgeGroup::factory()->create(['name' => $name])->getKey(),
        'name' => $name,
        'slug' => $slug,
        'is_active' => $active,
    ]);
}

function publicExperienceApprovedEntry(CompetitionCategory $category, string $name): CompetitionEntry
{
    $entry = CompetitionEntry::factory()->for($category, 'category')->create([
        'display_name' => $name,
    ]);
    DB::table('competition_entries')->where('id', $entry->getKey())->update(['status' => 'approved']);
    TournamentTeam::query()->whereKey($entry->tournament_team_id)->update(['name' => $name]);

    return $entry->refresh();
}

function publicExperienceMatch(
    CompetitionCategory $category,
    CompetitionEntry $home,
    CompetitionEntry $away,
    CompetitionMatchStatus $status = CompetitionMatchStatus::Scheduled,
    ?CompetitionGroup $group = null,
): CompetitionMatch {
    $match = CompetitionMatch::factory()->forCategory($category)->withDirectEntries($home, $away)
        ->when($group !== null, fn ($factory) => $factory->inGroup($group))
        ->create();
    DB::table('matches')->where('id', $match->getKey())->update([
        'status' => $status->value,
        'kickoff_at' => now()->addDay(),
    ]);

    return $match->refresh();
}

function publicExperienceResult(
    CompetitionMatch $match,
    string $status,
    int $homeScore,
    int $awayScore,
    string $decisionMethod = 'regular_time',
    ?int $homePenaltyScore = null,
    ?int $awayPenaltyScore = null,
): void {
    DB::table('match_results')->insert([
        'id' => (string) Str::uuid(),
        'competition_match_id' => $match->getKey(),
        'status' => $status,
        'home_score' => $homeScore,
        'away_score' => $awayScore,
        'decision_method' => $decisionMethod,
        'home_penalty_score' => $homePenaltyScore,
        'away_penalty_score' => $awayPenaltyScore,
        'confirmed_at' => $status === 'confirmed' ? now() : null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function publicExperienceStanding(CompetitionCategory $category, CompetitionEntry $entry, int $points, ?CompetitionGroup $group = null): void
{
    DB::table('competition_standings')->insert([
        'id' => (string) Str::uuid(),
        'competition_category_id' => $category->getKey(),
        'competition_group_id' => $group?->getKey(),
        'competition_entry_id' => $entry->getKey(),
        'rank' => 1,
        'played' => 6,
        'wins' => 5,
        'draws' => 1,
        'losses' => 0,
        'goals_for' => 88,
        'goals_against' => 2,
        'goal_difference' => 86,
        'points' => $points,
        'is_tied' => false,
        'rebuilt_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function publicExperienceStatistic(CompetitionCategory $category, CompetitionRoster $roster, int $goals): void
{
    DB::table('competition_player_statistics')->insert([
        'id' => (string) Str::uuid(),
        'competition_category_id' => $category->getKey(),
        'competition_roster_id' => $roster->getKey(),
        'appearances' => 8,
        'starts' => 8,
        'substitute_appearances' => 0,
        'goals' => $goals,
        'own_goals' => 0,
        'yellow_cards' => 1,
        'second_yellow_reds' => 0,
        'straight_red_cards' => 0,
        'rebuilt_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

test('public competitions hide drafts and render the shared competition navigation', function (): void {
    $draft = publicExperienceCompetition('Private Draft Competition', CompetitionStatus::Draft);
    $registration = publicExperienceCompetition('Open Registration Competition', CompetitionStatus::Registration);
    $active = publicExperienceCompetition('Active Competition');
    $completed = publicExperienceCompetition('Historical Competition', CompetitionStatus::Completed);
    $cancelled = publicExperienceCompetition('Cancelled Competition', CompetitionStatus::Cancelled);
    $category = publicExperienceCategory($active, 'Under 12', 'under-12');
    $home = publicExperienceApprovedEntry($category, 'North Team');
    $away = publicExperienceApprovedEntry($category, 'South Team');
    publicExperienceMatch($category, $home, $away);

    $this->get('/competitions')->assertOk()
        ->assertSee('Open Registration Competition')
        ->assertSee('Active Competition')
        ->assertSee('Historical Competition')
        ->assertSee('Cancelled Competition')
        ->assertDontSee($draft->name);

    $this->get('/competitions/' . $active->slug)
        ->assertOk()
        ->assertSee('Under 12')
        ->assertSee('North Team')
        ->assertSee('Ringkasan')
        ->assertSee('Pertandingan')
        ->assertSee('Hasil')
        ->assertSee('Klasemen')
        ->assertSee('Top Skor')
        ->assertSee('Peserta');

    $this->get('/competitions/' . $draft->slug)->assertNotFound();
    $this->get('/competitions/not-a-real-competition')->assertNotFound();
});

test('competition category selection is scoped and deterministic', function (): void {
    $competition = publicExperienceCompetition('Category Scope Competition');
    $otherCompetition = publicExperienceCompetition('Other Category Scope Competition');
    $first = publicExperienceCategory($competition, 'First Active', 'first-active');
    $second = publicExperienceCategory($competition, 'Second Active', 'second-active');
    $foreign = publicExperienceCategory($otherCompetition, 'Foreign Category', 'foreign-category');
    $firstEntry = publicExperienceApprovedEntry($first, 'First Category Team');
    $secondEntry = publicExperienceApprovedEntry($second, 'Second Category Team');

    $this->get('/competitions/' . $competition->slug . '/teams')
        ->assertOk()
        ->assertSee($firstEntry->display_name)
        ->assertDontSee($secondEntry->display_name);

    $this->get('/competitions/' . $competition->slug . '/teams?category=' . $second->slug)
        ->assertOk()
        ->assertSee($secondEntry->display_name)
        ->assertDontSee($firstEntry->display_name);

    $this->get('/competitions/' . $competition->slug . '/teams?category=' . $foreign->slug)->assertNotFound();
    $this->get('/competitions/' . $competition->slug . '/teams?category=unknown')->assertNotFound();
});

test('public results require a confirmed official result and keep penalty tallies separate', function (): void {
    $competition = publicExperienceCompetition('Official Results Competition');
    $category = publicExperienceCategory($competition, 'Open', 'open');
    $home = publicExperienceApprovedEntry($category, 'Penalty Home');
    $away = publicExperienceApprovedEntry($category, 'Penalty Away');
    $official = publicExperienceMatch($category, $home, $away, CompetitionMatchStatus::Completed);
    publicExperienceResult($official, 'confirmed', 1, 1, 'penalties', 5, 4);
    $draft = publicExperienceMatch($category, $away, $home, CompetitionMatchStatus::Completed);
    publicExperienceResult($draft, 'draft', 0, 8);

    $this->get('/competitions/' . $competition->slug . '/results?category=' . $category->slug)
        ->assertOk()
        ->assertSee('Penalty Home')
        ->assertSee('menang adu penalti')
        ->assertSee('aria-label="Hasil resmi 1 lawan 1"', false)
        ->assertSee('5–4')
        ->assertDontSee('0 – 8')
        ->assertDontSee('0-8');
});

test('live and cancelled matches do not expose provisional or invented scores', function (): void {
    $competition = publicExperienceCompetition('Live Status Competition');
    $category = publicExperienceCategory($competition, 'Open', 'open');
    $home = publicExperienceApprovedEntry($category, 'Live Home');
    $away = publicExperienceApprovedEntry($category, 'Live Away');
    $live = publicExperienceMatch($category, $home, $away, CompetitionMatchStatus::Live);
    publicExperienceResult($live, 'draft', 7, 2);
    $cancelled = publicExperienceMatch($category, $away, $home, CompetitionMatchStatus::Cancelled);

    $this->get('/matches/' . $live->getKey())
        ->assertOk()
        ->assertSee('Live / Sedang Berlangsung')
        ->assertSee('Skor sementara')
        ->assertDontSee('aria-label="Hasil resmi 7 lawan 2"', false);

    $this->get('/matches/' . $cancelled->getKey())
        ->assertOk()
        ->assertSee('Dibatalkan')
        ->assertDontSee('0 – 0')
        ->assertDontSee('0-0');
});

test('public standings and top scorer pages read their projections without private player fields', function (): void {
    $competition = publicExperienceCompetition('Projection Read Competition');
    $category = publicExperienceCategory($competition, 'Open', 'open');
    $topEntry = publicExperienceApprovedEntry($category, 'Projection Team');
    publicExperienceStanding($category, $topEntry, 77);

    $player = Student::factory()->create([
        'tenant_id' => $topEntry->tenant_id,
        'name' => 'Public Scorer Name',
        'birth_date' => '2000-01-02',
    ]);
    $roster = CompetitionRoster::factory()->create([
        'competition_entry_id' => $topEntry->getKey(),
        'student_id' => $player->getKey(),
    ]);
    $privateDocument = StudentDocument::factory()->create([
        'tenant_id' => $topEntry->tenant_id,
        'student_id' => $player->getKey(),
        'original_name' => 'private-player-document.pdf',
        'file_path' => 'private/player-document-secret.pdf',
    ]);
    publicExperienceStatistic($category, $roster, 19);

    $this->get('/competitions/' . $competition->slug . '/standings?category=' . $category->slug)
        ->assertOk()
        ->assertSee('Projection Team')
        ->assertSee('77')
        ->assertSee('88');

    $this->get('/competitions/' . $competition->slug . '/top-scorers?category=' . $category->slug)
        ->assertOk()
        ->assertSee('Public Scorer Name')
        ->assertSee('19')
        ->assertDontSee('2000-01-02')
        ->assertDontSee('private-player-document.pdf')
        ->assertDontSee('player-document-secret.pdf');

    $this->get(route('lts.player-documents.download', $privateDocument))->assertRedirect();
});

test('group standings stay separate and display projection tie state', function (): void {
    $competition = publicExperienceCompetition('Grouped Standings Competition', CompetitionStatus::Registration);
    $category = publicExperienceCategory($competition, 'Open', 'open');
    $groupA = CompetitionGroup::factory()->for($category, 'category')->create(['name' => 'Group A']);
    $groupB = CompetitionGroup::factory()->for($category, 'category')->create(['name' => 'Group B']);
    $entryA = publicExperienceApprovedEntry($category, 'Group A Entry');
    $entryB = publicExperienceApprovedEntry($category, 'Group B Entry');
    publicExperienceStanding($category, $entryA, 11, $groupA);
    publicExperienceStanding($category, $entryB, 22, $groupB);
    DB::table('competition_standings')->where('competition_entry_id', $entryA->getKey())->update(['is_tied' => true]);

    $this->get('/competitions/' . $competition->slug . '/standings?category=' . $category->slug . '&group=' . $groupA->getKey())
        ->assertOk()
        ->assertSee('Group A')
        ->assertSee('Group A Entry')
        ->assertSee('Setara')
        ->assertDontSee('Group B Entry');

    $this->get('/competitions/' . $competition->slug . '/standings?category=' . $category->slug . '&group=' . $groupB->getKey())
        ->assertOk()
        ->assertSee('Group B Entry')
        ->assertDontSee('Group A Entry');

    $this->get('/competitions/' . $competition->slug . '/standings?category=' . $category->slug . '&group=' . Str::uuid())
        ->assertNotFound();
});

test('top scorer rankings preserve shared sporting ranks for tied goals', function (): void {
    $competition = publicExperienceCompetition('Tied Scorers Competition');
    $category = publicExperienceCategory($competition, 'Open', 'open');
    $entry = publicExperienceApprovedEntry($category, 'Scorer Team');
    $players = collect(['Tied Scorer Alpha', 'Tied Scorer Beta', 'Third Scorer'])->map(
        fn (string $name): Student => Student::factory()->create(['tenant_id' => $entry->tenant_id, 'name' => $name]),
    );

    foreach ($players as $index => $player) {
        $roster = CompetitionRoster::factory()->create([
            'competition_entry_id' => $entry->getKey(),
            'student_id' => $player->getKey(),
        ]);
        publicExperienceStatistic($category, $roster, $index < 2 ? 9 : 5);
    }

    $response = $this->get('/competitions/' . $competition->slug . '/top-scorers?category=' . $category->slug)
        ->assertOk()
        ->assertSee('Tied Scorer Alpha')
        ->assertSee('Tied Scorer Beta')
        ->assertSee('Third Scorer');

    expect(substr_count($response->getContent(), 'text-center font-bold tabular-nums">1</td>'))->toBe(2)
        ->and(substr_count($response->getContent(), 'text-center font-bold tabular-nums">3</td>'))->toBe(1);
});

test('public team lists show approved entries only with their SSB', function (): void {
    $competition = publicExperienceCompetition('Public Teams Competition');
    $category = publicExperienceCategory($competition, 'Open', 'open');
    $approved = publicExperienceApprovedEntry($category, 'Separate Team Entry Name');
    $pending = CompetitionEntry::factory()->for($category, 'category')->create([
        'display_name' => 'Private Pending Entry',
    ]);

    $this->get('/competitions/' . $competition->slug . '/teams?category=' . $category->slug)
        ->assertOk()
        ->assertSee('Separate Team Entry Name')
        ->assertSee($approved->tenant->name)
        ->assertDontSee($pending->tournamentTeam->name);
});

test('global match index hides draft matches and validates filter values', function (): void {
    $competition = publicExperienceCompetition('Global Match Competition');
    $category = publicExperienceCategory($competition, 'Open', 'open');
    $home = publicExperienceApprovedEntry($category, 'Global Home');
    $away = publicExperienceApprovedEntry($category, 'Global Away');
    $scheduled = publicExperienceMatch($category, $home, $away);
    $draft = publicExperienceMatch($category, $away, $home, CompetitionMatchStatus::Draft);

    $this->get('/matches')
        ->assertOk()
        ->assertSee($scheduled->homeEntry->display_name)
        ->assertDontSee($draft->getKey());

    $this->getJson('/matches?status=untrusted-status')->assertUnprocessable();
    $this->get('/matches?sort=untrusted-column')->assertOk();
});

test('public club directory and detail pages are removed', function (): void {
    $this->get('/clubs')->assertNotFound();
    $this->get('/clubs/removed-public-club-page')->assertNotFound();
});

test('public match routes use UUIDs and no player profile route is added', function (): void {
    $competition = publicExperienceCompetition('UUID Match Competition');
    $category = publicExperienceCategory($competition, 'Open', 'open');
    $home = publicExperienceApprovedEntry($category, 'UUID Home');
    $away = publicExperienceApprovedEntry($category, 'UUID Away');
    $match = publicExperienceMatch($category, $home, $away);

    $this->get('/matches/' . $match->getKey())->assertOk();
    $this->get('/players')->assertNotFound();
    $this->get('/players/' . Str::uuid())->assertNotFound();
    $this->get('/platform/competitions')->assertNotFound();
    $this->get('/app/competitions')->assertNotFound();
});

test('public competition detail renders sanitized rich-editor description and hides empty html', function (): void {
    $competition = Competition::factory()->create([
        'name' => 'Piala Presiden Deskripsi',
        'type' => CompetitionType::League,
        'description' => '<p>Ini <strong>Deskripsi</strong> Resmi</p><script>alert(1)</script>',
    ]);
    $competition->authorizeLifecycleTransition();
    $competition->update(['status' => CompetitionStatus::Registration]);

    $ageGroup = CompetitionAgeGroup::query()->firstOrCreate(
        ['age' => 12],
        ['name' => 'U12', 'is_active' => true],
    );
    CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => $ageGroup->getKey(),
        'name' => 'U12',
        'slug' => 'u12',
        'is_active' => true,
    ]);

    $this->get('/competitions/' . $competition->slug)
        ->assertOk()
        ->assertSee('Tentang kompetisi')
        ->assertSee('<p>Ini <strong>Deskripsi</strong> Resmi</p>', false)
        ->assertDontSee('&lt;p&gt;', false)
        ->assertDontSee('alert(1)', false);

    $this->get('/competitions')
        ->assertOk()
        ->assertSee('Ini Deskripsi Resmi')
        ->assertDontSee('<p>Ini', false);

    $competition->update(['description' => '<p><br></p>']);

    expect($competition->fresh()->description)->toBeNull();

    $this->get('/competitions/' . $competition->slug)
        ->assertOk()
        ->assertDontSee('Tentang kompetisi')
        ->assertDontSee('&lt;p&gt;', false);
});

test('public standings mark teams ordered by a draw', function (): void {
    $competition = publicExperienceCompetition('Draw Standings Competition');
    $category = publicExperienceCategory($competition, 'Open', 'open');
    $entry = publicExperienceApprovedEntry($category, 'Drawn Entry');
    publicExperienceStanding($category, $entry, 11);
    DB::table('competition_standings')->where('competition_entry_id', $entry->getKey())->update(['decided_by_draw' => true, 'tie_group' => 1]);

    $this->get('/competitions/' . $competition->slug . '/standings?category=' . $category->slug)
        ->assertOk()
        ->assertSee('Diundi')
        ->assertSee('urutan tim dengan nilai sama persis ditentukan lewat undian')
        ->assertDontSee('Setara');
});

test('public standings without a draw show no draw note', function (): void {
    $competition = publicExperienceCompetition('No Draw Standings Competition');
    $category = publicExperienceCategory($competition, 'Open', 'open');
    $entry = publicExperienceApprovedEntry($category, 'Plain Entry');
    publicExperienceStanding($category, $entry, 11);

    $this->get('/competitions/' . $competition->slug . '/standings?category=' . $category->slug)
        ->assertOk()
        ->assertSee('Plain Entry')
        ->assertDontSee('Diundi');
});
