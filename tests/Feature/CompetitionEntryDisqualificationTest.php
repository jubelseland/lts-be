<?php

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionPaymentMethod;
use App\Enums\CompetitionPaymentStatus;
use App\Enums\CompetitionRosterStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionTemplateFormat;
use App\Enums\CompetitionType;
use App\Enums\MatchLineupRole;
use App\Enums\MatchResultStatus;
use App\Filament\Lts\Resources\Competitions\Pages\EditCompetition;
use App\Filament\Lts\Resources\Competitions\RelationManagers\CompetitionEntriesRelationManager;
use App\Filament\Lts\Resources\Entries\CompetitionEntries\CompetitionEntryResource;
use App\Filament\Lts\Resources\Entries\CompetitionEntries\Pages\EditCompetitionEntry;
use App\Filament\Lts\Resources\Entries\CompetitionEntries\Pages\ListCompetitionEntries;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\CompetitionMatchResource;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\Pages\EditCompetitionMatch;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\Pages\ListCompetitionMatches;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\Pages\ViewCompetitionMatchOperations;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\RelationManagers\MatchEventsRelationManager;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\RelationManagers\MatchLineupsRelationManager;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\Widgets\CompetitionMatchSummaryStats;
use App\Models\AgeClass;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionBracket;
use App\Models\CompetitionBracketTie;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionInvoice;
use App\Models\CompetitionMatch;
use App\Models\CompetitionPayment;
use App\Models\CompetitionRoster;
use App\Models\CompetitionRound;
use App\Models\CompetitionStanding;
use App\Models\CompetitionTemplate;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\MatchLineup;
use App\Models\Tenant;
use App\Models\TournamentTeam;
use App\Services\CompetitionBracketService;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\MatchLineupService;
use App\Services\MatchLiveSnapshotService;
use App\Services\MatchResultService;
use App\Services\StandingsService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Tables\Enums\FiltersLayout;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function dqSuperadmin(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    return $actor;
}

function dqCategory(CompetitionType $type, CompetitionStatus $status): CompetitionCategory
{
    $competition = Competition::factory()->create(['type' => $type]);
    $ageGroup = CompetitionAgeGroup::factory()->create(['age' => 12, 'name' => 'U12', 'is_active' => true]);
    $template = CompetitionTemplate::factory()->create([
        'format' => $type === CompetitionType::League ? CompetitionTemplateFormat::LeagueSingleRound : CompetitionTemplateFormat::SingleMatch,
        'is_active' => true,
    ]);

    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => $ageGroup->getKey(),
        'competition_template_id' => $template->getKey(),
        'team_limit' => 8,
        'is_active' => true,
    ]);
    Competition::query()->whereKey($competition->getKey())->update(['status' => $status->value]);

    return $category->refresh();
}

function dqEntry(CompetitionCategory $category, string $name): CompetitionEntry
{
    $tenant = Tenant::factory()->create(['name' => $name, 'status' => 'active']);
    $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'name' => $name . ' U12']);
    $entry = CompetitionEntry::factory()->create([
        'competition_category_id' => $category->getKey(),
        'tenant_id' => $tenant->getKey(),
        'tournament_team_id' => $team->getKey(),
        'display_name' => $name,
    ]);
    CompetitionEntry::query()->whereKey($entry->getKey())->update(['status' => CompetitionEntryStatus::Approved->value]);

    return $entry->refresh();
}

function dqScheduledMatch(CompetitionCategory $category, CompetitionEntry $home, CompetitionEntry $away, array $attributes = []): CompetitionMatch
{
    static $number = 0;

    $match = CompetitionMatch::factory()->create([
        'competition_category_id' => $category->getKey(),
        'home_entry_id' => $home->getKey(),
        'away_entry_id' => $away->getKey(),
        'match_number' => ++$number,
        ...$attributes,
    ]);
    CompetitionMatch::query()->whereKey($match->getKey())->update(['status' => CompetitionMatchStatus::Scheduled->value]);

    return $match->refresh();
}

function dqDraftMatch(CompetitionCategory $category, int $number): CompetitionMatch
{
    return CompetitionMatch::factory()->create([
        'competition_category_id' => $category->getKey(),
        'home_entry_id' => dqEntry($category, "Home {$number}")->getKey(),
        'away_entry_id' => dqEntry($category, "Away {$number}")->getKey(),
        'match_number' => $number,
    ]);
}

/** @return array{CompetitionCategory, array<string, CompetitionEntry>, array<string, CompetitionBracketTie>, array<string, CompetitionMatch>} */
function dqCupBracket(): array
{
    $category = dqCategory(CompetitionType::Tournament, CompetitionStatus::Registration);
    $entries = collect(['A', 'B', 'C', 'D'])->mapWithKeys(fn (string $name): array => [$name => dqEntry($category, $name)])->all();

    $bracket = CompetitionBracket::query()->create([
        'competition_category_id' => $category->getKey(),
        'competition_template_id' => $category->competition_template_id,
        'status' => 'locked',
    ]);
    $semiRound = CompetitionRound::factory()->for($category, 'category')->create(['sort_order' => 1]);
    $finalRound = CompetitionRound::factory()->for($category, 'category')->create(['sort_order' => 2]);

    $tie = fn (CompetitionRound $round, int $number, array $attributes): CompetitionBracketTie => CompetitionBracketTie::query()->create([
        'competition_bracket_id' => $bracket->getKey(),
        'competition_round_id' => $round->getKey(),
        'tie_number' => $number,
        'sort_order' => $number,
        ...$attributes,
    ]);

    $semiOne = $tie($semiRound, 1, ['home_entry_id' => $entries['A']->getKey(), 'away_entry_id' => $entries['B']->getKey()]);
    $semiTwo = $tie($semiRound, 2, ['home_entry_id' => $entries['C']->getKey(), 'away_entry_id' => $entries['D']->getKey()]);
    $final = $tie($finalRound, 3, ['home_source_tie_id' => $semiOne->getKey(), 'away_source_tie_id' => $semiTwo->getKey()]);

    $matches = [
        'semiOne' => dqScheduledMatch($category, $entries['A'], $entries['B'], [
            'competition_round_id' => $semiRound->getKey(), 'competition_bracket_tie_id' => $semiOne->getKey(), 'leg_number' => 1,
        ]),
        'semiTwo' => dqScheduledMatch($category, $entries['C'], $entries['D'], [
            'competition_round_id' => $semiRound->getKey(), 'competition_bracket_tie_id' => $semiTwo->getKey(), 'leg_number' => 1,
        ]),
    ];

    Competition::query()->whereKey($category->competition_id)->update(['status' => CompetitionStatus::Active->value]);

    return [$category->refresh(), $entries, ['semiOne' => $semiOne, 'semiTwo' => $semiTwo, 'final' => $final], $matches];
}

test('disqualifying a cup team awards its scheduled match to the opponent and advances them', function (): void {
    [, $entries, $ties, $matches] = dqCupBracket();
    $actor = dqSuperadmin();

    $updated = app(CompetitionEntryLifecycleService::class)->disqualify($entries['A'], $actor, 'Memalsukan data usia pemain.');

    $match = $matches['semiOne']->fresh(['result']);
    $semiOne = $ties['semiOne']->fresh();
    $final = $ties['final']->fresh();

    expect($updated->status)->toBe(CompetitionEntryStatus::Disqualified)
        ->and($updated->disqualification_reason)->toBe('Memalsukan data usia pemain.')
        ->and($updated->disqualified_by_lts_user_id)->toBe($actor->getKey())
        ->and($updated->disqualified_at)->not->toBeNull()
        ->and($match->status)->toBe(CompetitionMatchStatus::Completed)
        ->and($match->result->status)->toBe(MatchResultStatus::Confirmed)
        ->and($match->result->home_score)->toBe(0)
        ->and($match->result->away_score)->toBe(MatchResultService::WALKOVER_SCORE)
        ->and($match->result->notes)->toContain('Menang WO')
        ->and($semiOne->winner_entry_id)->toBe($entries['B']->getKey())
        ->and($final->home_entry_id)->toBe($entries['B']->getKey())
        ->and($matches['semiTwo']->fresh()->status)->toBe(CompetitionMatchStatus::Scheduled);
});

test('a team that meets a disqualified team later advances without playing', function (): void {
    [, $entries, $ties] = dqCupBracket();
    $actor = dqSuperadmin();
    $brackets = app(CompetitionBracketService::class);

    $brackets->forceTieWinner($ties['semiOne'], $entries['A']);
    expect($ties['final']->fresh()->home_entry_id)->toBe($entries['A']->getKey());

    CompetitionMatch::query()->where('competition_bracket_tie_id', $ties['semiOne']->getKey())
        ->update(['status' => CompetitionMatchStatus::Cancelled->value]);

    app(CompetitionEntryLifecycleService::class)->disqualify($entries['A']->refresh(), $actor, 'Pelanggaran berat.');
    $brackets->forceTieWinner($ties['semiTwo'], $entries['C']);

    $final = $ties['final']->fresh();

    expect($final->away_entry_id)->toBe($entries['C']->getKey())
        ->and($final->winner_entry_id)->toBe($entries['C']->getKey())
        ->and($final->matches()->count())->toBe(0);
});

test('a match that is live or awaiting a result blocks the disqualification', function (): void {
    [, $entries, , $matches] = dqCupBracket();
    CompetitionMatch::query()->whereKey($matches['semiOne']->getKey())->update(['status' => CompetitionMatchStatus::Live->value]);

    expect(fn () => app(CompetitionEntryLifecycleService::class)->disqualify($entries['A'], dqSuperadmin(), 'Pelanggaran.'))
        ->toThrow(ValidationException::class, 'sedang berlangsung');

    expect($entries['A']->fresh()->status)->toBe(CompetitionEntryStatus::Approved)
        ->and($matches['semiTwo']->fresh()->status)->toBe(CompetitionMatchStatus::Scheduled);
});

test('a reason is required and registration-phase entries without matches are withdrawn instead', function (): void {
    $category = dqCategory(CompetitionType::Tournament, CompetitionStatus::Registration);
    $entry = dqEntry($category, 'Pendaftar');
    $service = app(CompetitionEntryLifecycleService::class);
    $actor = dqSuperadmin();

    expect($service->canBeDisqualified($entry))->toBeFalse()
        ->and(fn () => $service->disqualify($entry, $actor, '   '))->toThrow(ValidationException::class, 'Alasan diskualifikasi wajib diisi')
        ->and(fn () => $service->disqualify($entry, $actor, 'Pelanggaran'))->toThrow(ValidationException::class, 'Tarik pendaftaran')
        ->and($entry->fresh()->status)->toBe(CompetitionEntryStatus::Approved);

    dqScheduledMatch($category, $entry, dqEntry($category, 'Lawan'));

    expect($service->canBeDisqualified($entry->fresh()))->toBeTrue();
});

test('league standings stop counting a disqualified team while its unplayed matches go to the opponents', function (): void {
    $category = dqCategory(CompetitionType::League, CompetitionStatus::Active);
    $a = dqEntry($category, 'A');
    $b = dqEntry($category, 'B');
    $c = dqEntry($category, 'C');
    $actor = dqSuperadmin();

    $played = dqScheduledMatch($category, $b, $c);
    $matchAB = dqScheduledMatch($category, $a, $b);
    $matchAC = dqScheduledMatch($category, $c, $a);

    app(MatchResultService::class)->confirmWalkover($played, $b, 'Uji data', $actor);
    app(StandingsService::class)->rebuildCategory($category);
    expect(CompetitionStanding::query()->where('competition_category_id', $category->getKey())->count())->toBe(3);

    app(CompetitionEntryLifecycleService::class)->disqualify($a, $actor, 'Tidak memenuhi syarat.');

    $standings = CompetitionStanding::query()->where('competition_category_id', $category->getKey())->get()->keyBy('competition_entry_id');

    expect($matchAB->fresh()->status)->toBe(CompetitionMatchStatus::Completed)
        ->and($matchAC->fresh()->result->away_score)->toBe(0)
        ->and($matchAC->fresh()->result->home_score)->toBe(MatchResultService::WALKOVER_SCORE)
        ->and($standings->has($a->getKey()))->toBeFalse()
        ->and($standings)->toHaveCount(2)
        ->and($standings[$b->getKey()]->played)->toBe(1)
        ->and($standings[$c->getKey()]->played)->toBe(1);
});

test('lts admins see the disqualify action only for approved teams of a running competition', function (): void {
    [$category, $entries] = dqCupBracket();
    $pending = dqEntry($category, 'Pending');
    CompetitionEntry::query()->whereKey($pending->getKey())->update(['status' => CompetitionEntryStatus::Submitted->value]);
    $actor = dqSuperadmin();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::actingAs($actor, 'lts')
        ->test(ListCompetitionEntries::class)
        ->mountAction(TestAction::make('review')->table($entries['A']))
        ->assertMountedActionModalSee('Diskualifikasi')
        ->assertMountedActionModalDontSee('Tarik pendaftaran');

    Livewire::actingAs($actor, 'lts')
        ->test(ListCompetitionEntries::class)
        ->mountAction(TestAction::make('review')->table($pending))
        ->assertMountedActionModalDontSee('Diskualifikasi');

    Livewire::actingAs($actor, 'lts')
        ->test(ListCompetitionEntries::class)
        ->mountAction(TestAction::make('review')->table($entries['A']))
        ->callAction('disqualify', ['reason' => 'Pelanggaran aturan kompetisi.'])
        ->assertHasNoActionErrors();

    expect($entries['A']->fresh()->status)->toBe(CompetitionEntryStatus::Disqualified);
});

test('a walkover result is flagged and shown as a disqualification on the public match snapshot', function (): void {
    [, $entries, , $matches] = dqCupBracket();

    app(CompetitionEntryLifecycleService::class)->disqualify($entries['A'], dqSuperadmin(), 'Pelanggaran aturan.');

    $result = $matches['semiOne']->fresh(['result'])->result;
    $snapshot = app(MatchLiveSnapshotService::class)->forMatch($matches['semiOne']->fresh());

    expect($result->is_walkover)->toBeTrue()
        ->and($snapshot['winner'])->toBe('away')
        ->and($snapshot['walkover'])->toBe('Menang WO · A didiskualifikasi');

    $this->get(route('public.matches.show', ['match' => $matches['semiOne']->getKey()]))
        ->assertOk()
        ->assertSee('Menang WO · A didiskualifikasi');
});

test('the entry edit page notifies and reloads after disqualifying', function (): void {
    [, $entries] = dqCupBracket();
    $actor = dqSuperadmin();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::actingAs($actor, 'lts')
        ->test(EditCompetitionEntry::class, ['record' => $entries['A']->getKey()])
        ->assertActionVisible('disqualify')
        ->callAction('disqualify', ['reason' => 'Pelanggaran aturan kompetisi.'])
        ->assertNotified('Peserta didiskualifikasi')
        ->assertRedirect(CompetitionEntryResource::getUrl('edit', ['record' => $entries['A']]));

    expect($entries['A']->fresh()->status)->toBe(CompetitionEntryStatus::Disqualified);
});

test('the registered SSB tab of a competition opens the same review modal as the entries list', function (): void {
    [$category, $entries] = dqCupBracket();
    $actor = dqSuperadmin();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $manager = Livewire::actingAs($actor, 'lts')
        ->test(CompetitionEntriesRelationManager::class, [
            'ownerRecord' => $category->competition,
            'pageClass' => EditCompetition::class,
        ])
        ->assertTableActionDoesNotExist('viewEntry')
        ->mountTableAction('review', $entries['A'])
        ->assertMountedActionModalSee('Informasi pendaftaran')
        ->assertMountedActionModalSee('Diskualifikasi');

    $manager
        ->callAction(TestAction::make('disqualify')->table($entries['A']), ['reason' => 'Pelanggaran aturan.']);

    expect($entries['A']->fresh()->status)->toBe(CompetitionEntryStatus::Disqualified);
});

/** @return array<string, CompetitionEntry> */
function bulkReviewEntries(): array
{
    $category = dqCategory(CompetitionType::Tournament, CompetitionStatus::Registration);
    CompetitionCategory::query()->whereKey($category->getKey())->update(['registration_fee' => 250000]);

    $make = function (string $name, CompetitionEntryStatus $status) use ($category): CompetitionEntry {
        $entry = dqEntry($category, $name);
        $ageClass = AgeClass::factory()->for($entry->tenant)->create(['age' => 12, 'name' => 'U12']);
        TournamentTeam::query()->whereKey($entry->tournament_team_id)->update(['age_class_id' => $ageClass->getKey()]);
        CompetitionEntry::query()->whereKey($entry->getKey())->update(['status' => $status->value, 'submitted_at' => now()]);

        return $entry->refresh();
    };

    $withProof = $make('Bukti FC', CompetitionEntryStatus::Submitted);
    $invoice = CompetitionInvoice::create([
        'competition_entry_id' => $withProof->getKey(),
        'invoice_number' => 'INV/2026/12/B1',
        'amount' => 250000,
        'issued_at' => now(),
    ]);
    $payment = CompetitionPayment::create([
        'competition_invoice_id' => $invoice->getKey(),
        'amount' => 250000,
        'method' => CompetitionPaymentMethod::Qris,
        'status' => CompetitionPaymentStatus::PendingVerification,
        'paid_at' => now(),
        'proof_path' => 'competition-payment-proofs/bulk.png',
        'proof_original_name' => 'bulk.png',
    ]);

    $noProof = $make('Tanpa Bukti FC', CompetitionEntryStatus::Submitted);
    CompetitionInvoice::create([
        'competition_entry_id' => $noProof->getKey(),
        'invoice_number' => 'INV/2026/12/B2',
        'amount' => 250000,
        'issued_at' => now(),
    ]);

    $alreadyApproved = $make('Sudah FC', CompetitionEntryStatus::Approved);

    return ['withProof' => $withProof, 'noProof' => $noProof, 'approved' => $alreadyApproved, 'payment' => $payment, 'category' => $category];
}

test('bulk approve previews proofs, skips entries without proof, and verifies pending payments', function (): void {
    $set = bulkReviewEntries();
    $actor = dqSuperadmin();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::actingAs($actor, 'lts')
        ->test(ListCompetitionEntries::class)
        ->assertActionExists(TestAction::make('review')->table($set['withProof']))
        ->selectTableRecords([$set['withProof']->getKey(), $set['noProof']->getKey(), $set['approved']->getKey()])
        ->mountAction(TestAction::make('approveSelected')->table()->bulk())
        ->assertMountedActionModalSee(['Akan diterima', 'Dilewati', 'Belum ada bukti pembayaran', 'Terima 1 pendaftaran', 'Bukti FC'])
        ->callMountedAction()
        ->assertNotified();

    expect($set['withProof']->fresh()->status)->toBe(CompetitionEntryStatus::Approved)
        ->and($set['payment']->fresh()->status)->toBe(CompetitionPaymentStatus::Verified)
        ->and($set['noProof']->fresh()->status)->toBe(CompetitionEntryStatus::Submitted)
        ->and($set['approved']->fresh()->status)->toBe(CompetitionEntryStatus::Approved);
});

test('bulk reject requires a reason and only rejects processable entries', function (): void {
    $set = bulkReviewEntries();
    $actor = dqSuperadmin();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::actingAs($actor, 'lts')
        ->test(ListCompetitionEntries::class)
        ->selectTableRecords([$set['withProof']->getKey(), $set['noProof']->getKey(), $set['approved']->getKey()])
        ->mountAction(TestAction::make('rejectSelected')->table()->bulk())
        ->callMountedAction()
        ->assertHasFormErrors(['reason' => 'required']);

    Livewire::actingAs($actor, 'lts')
        ->test(ListCompetitionEntries::class)
        ->selectTableRecords([$set['withProof']->getKey(), $set['noProof']->getKey(), $set['approved']->getKey()])
        ->callAction(TestAction::make('rejectSelected')->table()->bulk(), ['reason' => 'Dokumen tidak lengkap.'])
        ->assertNotified();

    expect($set['withProof']->fresh()->status)->toBe(CompetitionEntryStatus::Rejected)
        ->and($set['noProof']->fresh()->status)->toBe(CompetitionEntryStatus::Rejected)
        ->and($set['approved']->fresh()->status)->toBe(CompetitionEntryStatus::Approved);
});

test('the registered SSB tab lists only accepted entries and cannot take them back', function (): void {
    $set = bulkReviewEntries();
    $rejected = dqEntry($set['category'], 'Ditolak FC');
    CompetitionEntry::query()->whereKey($rejected->getKey())->update(['status' => CompetitionEntryStatus::Rejected->value]);
    $competition = $set['category']->competition;
    $actor = dqSuperadmin();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::actingAs($actor, 'lts')
        ->test(CompetitionEntriesRelationManager::class, ['ownerRecord' => $competition, 'pageClass' => EditCompetition::class])
        ->assertCanSeeTableRecords([$set['approved']])
        ->assertCanNotSeeTableRecords([$set['withProof'], $set['noProof'], $rejected])
        ->assertActionDoesNotExist(TestAction::make('approveSelected')->table()->bulk())
        ->mountTableAction('review', $set['approved'])
        ->assertMountedActionModalSee('Informasi pendaftaran')
        ->assertMountedActionModalDontSee('Tarik pendaftaran');

    expect(CompetitionEntriesRelationManager::getBadge($competition, EditCompetition::class))->toBe('1');

    Livewire::actingAs($actor, 'lts')
        ->test(ListCompetitionEntries::class)
        ->assertActionExists(TestAction::make('approveSelected')->table()->bulk())
        ->assertActionExists(TestAction::make('rejectSelected')->table()->bulk())
        ->mountTableAction('review', $set['approved'])
        ->assertMountedActionModalSee('Tarik pendaftaran');
});

test('accepting an entry that breaks a registration rule explains why instead of silently staying open', function (): void {
    $set = bulkReviewEntries();
    $actor = dqSuperadmin();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::actingAs($actor, 'lts')
        ->test(ListCompetitionEntries::class)
        ->mountTableAction('review', $set['noProof'])
        ->callAction(TestAction::make('accept')->table($set['noProof']))
        ->assertNotified('Pendaftaran tidak dapat diproses')
        ->assertActionNotMounted();

    expect($set['noProof']->fresh()->status)->toBe(CompetitionEntryStatus::Submitted);
});

test('assign SSB stays visible but disabled with a reason while the competition is not open for registration', function (): void {
    $category = dqCategory(CompetitionType::Tournament, CompetitionStatus::Draft);
    $actor = dqSuperadmin();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $manager = Livewire::actingAs($actor, 'lts')
        ->test(CompetitionEntriesRelationManager::class, [
            'ownerRecord' => $category->competition,
            'pageClass' => EditCompetition::class,
        ])
        ->assertTableActionVisible('assignSsb')
        ->assertTableActionDisabled('assignSsb');

    Competition::query()->whereKey($category->competition_id)->update(['status' => CompetitionStatus::Registration->value]);

    Livewire::actingAs($actor, 'lts')
        ->test(CompetitionEntriesRelationManager::class, [
            'ownerRecord' => $category->competition->refresh(),
            'pageClass' => EditCompetition::class,
        ])
        ->assertTableActionEnabled('assignSsb');
});

test('the review modal states whether the entry is ready to be accepted and why not', function (): void {
    $set = bulkReviewEntries();
    $actor = dqSuperadmin();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $manager = Livewire::actingAs($actor, 'lts')
        ->test(ListCompetitionEntries::class)
        ->mountTableAction('review', $set['withProof'])
        ->assertMountedActionModalSee(['Siap diterima', 'Menunggu verifikasi', 'Bukti FC'])
        ->unmountAction()
        ->mountTableAction('review', $set['noProof'])
        ->assertMountedActionModalSee(['Belum bisa diterima', 'Belum ada bukti pembayaran']);
});

function lineupVerifiedRoster(CompetitionEntry $entry, ?int $jersey): CompetitionRoster
{
    $roster = CompetitionRoster::factory()->create(['competition_entry_id' => $entry->getKey(), 'jersey_number' => $jersey]);
    CompetitionRoster::query()->whereKey($roster->getKey())->update(['status' => CompetitionRosterStatus::Verified->value]);

    return $roster->refresh();
}

test('auto fill makes the lowest jersey numbers starters, names one captain per side, and never duplicates players', function (): void {
    [$category, $entries] = dqCupBracket();
    $match = dqScheduledMatch($category, $entries['A'], $entries['B']);
    $actor = dqSuperadmin();

    foreach (range(1, 14) as $number) {
        lineupVerifiedRoster($entries['A'], $number === 14 ? null : $number);
    }
    lineupVerifiedRoster($entries['B'], 7);
    lineupVerifiedRoster($entries['B'], 3);

    $service = app(MatchLineupService::class);

    expect($service->autoFill($match, $actor))->toBe(16);

    $home = MatchLineup::query()->where('competition_match_id', $match->getKey())
        ->whereHas('roster', fn ($query) => $query->where('competition_entry_id', $entries['A']->getKey()));

    expect((clone $home)->where('role', MatchLineupRole::Starter)->count())->toBe(11)
        ->and((clone $home)->where('role', MatchLineupRole::Substitute)->count())->toBe(3)
        ->and((clone $home)->where('is_captain', true)->count())->toBe(1)
        ->and((clone $home)->where('is_captain', true)->first()->roster->jersey_number)->toBe(1)
        ->and((clone $home)->whereHas('roster', fn ($query) => $query->whereNull('jersey_number'))->first()->role)->toBe(MatchLineupRole::Substitute);

    expect($service->autoFill($match, $actor))->toBe(0)
        ->and($service->autoFill($match, $actor, 5, replaceExisting: true))->toBe(16)
        ->and(MatchLineup::query()->where('competition_match_id', $match->getKey())->where('role', MatchLineupRole::Starter)->count())->toBe(7);
});

test('auto fill is refused once the match is no longer scheduled', function (): void {
    [$category, $entries] = dqCupBracket();
    $match = dqScheduledMatch($category, $entries['A'], $entries['B']);
    lineupVerifiedRoster($entries['A'], 1);
    CompetitionMatch::query()->whereKey($match->getKey())->update(['status' => CompetitionMatchStatus::Live->value]);

    expect(fn () => app(MatchLineupService::class)->autoFill($match->fresh(), dqSuperadmin()))
        ->toThrow(ValidationException::class, 'hanya dapat diubah saat pertandingan Terjadwal');
});

test('the lineup tab offers auto fill and bulk role changes while scheduled and shows them disabled otherwise', function (): void {
    [$category, $entries] = dqCupBracket();
    $match = dqScheduledMatch($category, $entries['A'], $entries['B']);
    $actor = dqSuperadmin();
    $rosters = collect(range(1, 3))->map(fn (int $number): CompetitionRoster => lineupVerifiedRoster($entries['A'], $number));

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $manager = fn (CompetitionMatch $record) => Livewire::actingAs($actor, 'lts')->test(MatchLineupsRelationManager::class, [
        'ownerRecord' => $record,
        'pageClass' => ViewCompetitionMatchOperations::class,
    ]);

    $manager($match)
        ->assertTableActionVisible('autoFillLineup')
        ->callTableAction('autoFillLineup', data: ['starters' => 2, 'replace_existing' => false])
        ->assertNotified('3 pemain ditambahkan ke susunan');

    expect(MatchLineup::query()->where('competition_match_id', $match->getKey())->where('role', MatchLineupRole::Starter)->count())->toBe(2);

    $manager($match->fresh())
        ->selectTableRecords([$rosters[0]->getKey(), $rosters[1]->getKey()])
        ->callAction(TestAction::make('setSubstitute')->table()->bulk())
        ->assertNotified('2 pemain diperbarui');

    expect(MatchLineup::query()->where('competition_match_id', $match->getKey())->where('role', MatchLineupRole::Starter)->count())->toBe(0);

    $manager($match->fresh())
        ->selectTableRecords([$rosters[0]->getKey()])
        ->callAction(TestAction::make('removeFromLineup')->table()->bulk())
        ->assertNotified('1 pemain diperbarui');

    expect(MatchLineup::query()->where('competition_match_id', $match->getKey())->count())->toBe(2);

    CompetitionMatch::query()->whereKey($match->getKey())->update(['status' => CompetitionMatchStatus::Live->value]);

    $manager($match->fresh())
        ->assertTableActionVisible('autoFillLineup')
        ->assertTableActionDisabled('autoFillLineup');

    CompetitionMatch::query()->whereKey($match->getKey())->update(['status' => CompetitionMatchStatus::Draft->value]);

    $manager($match->fresh())->assertTableActionDisabled('autoFillLineup');
});

test('the match list shows filters above the table, a status summary, and icon-only row actions with tooltips', function (): void {
    $category = dqCategory(CompetitionType::Tournament, CompetitionStatus::Registration);
    $draft = dqDraftMatch($category, 901);
    $scheduled = dqScheduledMatch($category, dqEntry($category, 'Alpha'), dqEntry($category, 'Beta'));
    $actor = dqSuperadmin();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $list = Livewire::actingAs($actor, 'lts')->test(ListCompetitionMatches::class)
        ->assertCanSeeTableRecords([$draft, $scheduled])
        ->assertTableActionVisible('schedule', $draft)
        ->assertTableActionHidden('schedule', $scheduled)
        ->assertTableActionVisible('postpone', $scheduled)
        ->assertTableActionHidden('postpone', $draft);

    $list->assertActionDoesNotExist('create');

    $table = $list->instance()->getTable();

    expect($table->getFiltersLayout())->toBe(FiltersLayout::AboveContent);

    foreach (['operations', 'schedule', 'reschedule', 'postpone', 'cancel', 'deleteDraft'] as $name) {
        $action = $table->getAction($name);
        expect($action->isIconButton())->toBeTrue("{$name} harus berupa tombol ikon")
            ->and($action->getTooltip())->not->toBeNull("{$name} harus memiliki tooltip");
    }
});

test('the match summary widget counts matches per status and follows the table filters', function (): void {
    $category = dqCategory(CompetitionType::Tournament, CompetitionStatus::Registration);
    dqDraftMatch($category, 911);
    dqDraftMatch($category, 912);
    dqScheduledMatch($category, dqEntry($category, 'Alpha'), dqEntry($category, 'Beta'));
    $cancelled = dqDraftMatch($category, 913);
    CompetitionMatch::query()->whereKey($cancelled->getKey())->update(['status' => CompetitionMatchStatus::Cancelled->value]);
    $actor = dqSuperadmin();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $stats = fn (array $filters = []) => Livewire::actingAs($actor, 'lts')->test(CompetitionMatchSummaryStats::class, [
        'pageClass' => ListCompetitionMatches::class,
        'tableFilters' => $filters,
    ]);

    $otherCompetition = Competition::factory()->create(['type' => CompetitionType::Tournament]);
    $otherCategory = CompetitionCategory::factory()->for($otherCompetition)->create([
        'competition_age_group_id' => $category->competition_age_group_id,
        'competition_template_id' => $category->competition_template_id,
        'team_limit' => 8,
        'is_active' => true,
    ]);
    Competition::query()->whereKey($otherCompetition->getKey())->update(['status' => CompetitionStatus::Registration->value]);
    dqDraftMatch($otherCategory, 914);

    $valuesOf = fn ($widget): array => collect((fn () => $this->getStats())->call($widget->instance()))
        ->map(fn ($stat) => (string) $stat->getValue())->all();

    $unfiltered = $stats()->assertSee('Total pertandingan')->assertSee('Ditunda / batal');
    expect($valuesOf($unfiltered))->toBe(['5', '3', '1', '0', '0', '1']);

    $filtered = $stats(['competition' => ['competition_id' => $category->competition_id]]);
    expect($valuesOf($filtered))->toBe(['4', '2', '1', '0', '0', '1']);

    $onDraftTab = Livewire::actingAs($actor, 'lts')->test(CompetitionMatchSummaryStats::class, [
        'pageClass' => ListCompetitionMatches::class,
        'activeTab' => 'draf',
    ]);
    expect($valuesOf($onDraftTab))->toBe(['5', '3', '1', '0', '0', '1']);
});

test('the draft edit page schedules a draft through a form and lands on the match operations page', function (): void {
    $category = dqCategory(CompetitionType::Tournament, CompetitionStatus::Registration);
    $match = dqDraftMatch($category, 902);
    $actor = dqSuperadmin();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $page = fn () => Livewire::actingAs($actor, 'lts')->test(EditCompetitionMatch::class, ['record' => $match->getKey()]);

    $page()->assertActionVisible('schedule')
        ->assertActionVisible('changeStatus')
        ->callAction('schedule', data: ['kickoff_at' => null])
        ->assertHasActionErrors(['kickoff_at' => 'required']);

    expect($match->fresh()->status)->toBe(CompetitionMatchStatus::Draft);

    $page()->callAction('schedule', data: ['kickoff_at' => '2027-01-10 15:00:00', 'matchday' => 3])
        ->assertNotified('Pertandingan berhasil dijadwalkan')
        ->assertRedirect();

    expect($match->fresh())
        ->status->toBe(CompetitionMatchStatus::Scheduled)
        ->matchday->toBe(3);
});

test('the draft edit page changes status through one form: to scheduled with a schedule or to cancelled with a reason', function (): void {
    $category = dqCategory(CompetitionType::Tournament, CompetitionStatus::Registration);
    $toSchedule = dqDraftMatch($category, 903);
    $toCancel = dqDraftMatch($category, 904);
    $actor = dqSuperadmin();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::actingAs($actor, 'lts')->test(EditCompetitionMatch::class, ['record' => $toSchedule->getKey()])
        ->callAction('changeStatus', data: ['target_status' => CompetitionMatchStatus::Scheduled->value, 'kickoff_at' => '2027-02-01 09:00:00'])
        ->assertHasNoActionErrors();

    Livewire::actingAs($actor, 'lts')->test(EditCompetitionMatch::class, ['record' => $toCancel->getKey()])
        ->callAction('changeStatus', data: ['target_status' => CompetitionMatchStatus::Cancelled->value, 'status_reason' => ''])
        ->assertHasActionErrors(['status_reason' => 'required']);

    Livewire::actingAs($actor, 'lts')->test(EditCompetitionMatch::class, ['record' => $toCancel->getKey()])
        ->callAction('changeStatus', data: ['target_status' => CompetitionMatchStatus::Cancelled->value, 'status_reason' => 'Lapangan tidak tersedia'])
        ->assertHasNoActionErrors();

    expect($toSchedule->fresh()->status)->toBe(CompetitionMatchStatus::Scheduled)
        ->and($toCancel->fresh()->status)->toBe(CompetitionMatchStatus::Cancelled)
        ->and($toCancel->fresh()->status_reason)->toBe('Lapangan tidak tersedia');
});

test('lineup and timeline row actions are icon buttons with tooltips', function (): void {
    [$category, $entries] = dqCupBracket();
    $match = dqScheduledMatch($category, $entries['A'], $entries['B']);
    $actor = dqSuperadmin();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $actionsOf = fn (string $manager): array => Livewire::actingAs($actor, 'lts')->test($manager, [
        'ownerRecord' => $match,
        'pageClass' => ViewCompetitionMatchOperations::class,
    ])->instance()->getTable()->getActions();

    $lineupActions = $actionsOf(MatchLineupsRelationManager::class);
    $eventActions = $actionsOf(MatchEventsRelationManager::class);

    expect(array_map(fn ($action): string => $action->getName(), array_values($lineupActions)))->toBe(['addToLineup', 'editPlayer', 'removePlayer'])
        ->and(array_map(fn ($action): string => $action->getName(), array_values($eventActions)))->toBe(['editEvent', 'deleteEvent']);

    foreach ([...$lineupActions, ...$eventActions] as $action) {
        $name = $action->getName();
        expect($action->isIconButton())->toBeTrue("{$name} harus berupa tombol ikon")
            ->and($action->getTooltip())->not->toBeNull("{$name} harus memiliki tooltip");
    }
});

test('the draft edit page does not answer 403 to follow-up requests once the draft has been scheduled', function (): void {
    $category = dqCategory(CompetitionType::Tournament, CompetitionStatus::Registration);
    $match = dqDraftMatch($category, 905);
    $actor = dqSuperadmin();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::actingAs($actor, 'lts')->test(EditCompetitionMatch::class, ['record' => $match->getKey()])
        ->callAction('schedule', data: ['kickoff_at' => '2027-01-10 15:00:00'])
        ->assertRedirect()
        ->call('$refresh')
        ->assertOk();

    expect($match->fresh()->status)->toBe(CompetitionMatchStatus::Scheduled);
});

test('the merged match monitor page filters records with status tabs', function (): void {
    $category = dqCategory(CompetitionType::Tournament, CompetitionStatus::Registration);
    $draft = dqDraftMatch($category, 921);
    $scheduled = dqScheduledMatch($category, dqEntry($category, 'Alpha'), dqEntry($category, 'Beta'));
    $live = dqScheduledMatch($category, dqEntry($category, 'Gamma'), dqEntry($category, 'Delta'));
    CompetitionMatch::query()->whereKey($live->getKey())->update(['status' => CompetitionMatchStatus::Live->value]);
    $postponed = dqDraftMatch($category, 922);
    CompetitionMatch::query()->whereKey($postponed->getKey())->update(['status' => CompetitionMatchStatus::Postponed->value]);
    $actor = dqSuperadmin();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $list = fn (string $tab) => Livewire::actingAs($actor, 'lts')->test(ListCompetitionMatches::class)->set('activeTab', $tab);

    $list('semua')->assertCanSeeTableRecords([$draft, $scheduled, $live->fresh(), $postponed->fresh()]);
    $list('live')->assertCanSeeTableRecords([$live->fresh()])->assertCanNotSeeTableRecords([$draft, $scheduled, $postponed->fresh()]);
    $list('terjadwal')->assertCanSeeTableRecords([$scheduled])->assertCanNotSeeTableRecords([$draft, $live->fresh()]);
    $list('draf')->assertCanSeeTableRecords([$draft])->assertCanNotSeeTableRecords([$scheduled, $live->fresh(), $postponed->fresh()]);
    $list('ditunda_batal')->assertCanSeeTableRecords([$postponed->fresh()])->assertCanNotSeeTableRecords([$draft, $scheduled]);
});

test('the card view shows live scoreboard cards inside the same page and keeps the row actions', function (): void {
    $category = dqCategory(CompetitionType::Tournament, CompetitionStatus::Registration);
    $scheduled = dqScheduledMatch($category, dqEntry($category, 'Alpha'), dqEntry($category, 'Beta'));
    $live = dqScheduledMatch($category, dqEntry($category, 'Gamma'), dqEntry($category, 'Delta'));
    CompetitionMatch::query()->whereKey($live->getKey())->update(['status' => CompetitionMatchStatus::Live->value]);
    $actor = dqSuperadmin();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $tableView = Livewire::actingAs($actor, 'lts')->test(ListCompetitionMatches::class);
    expect($tableView->instance()->isCardView())->toBeFalse()
        ->and($tableView->instance()->getTable()->getContentGrid())->toBeNull();

    $cards = Livewire::actingAs($actor, 'lts')->test(ListCompetitionMatches::class)
        ->set('viewMode', 'kartu')
        ->assertCanSeeTableRecords([$scheduled, $live->fresh()])
        ->assertSee('Skor sementara')
        ->assertSee('Gamma')
        ->assertSee('Alpha')
        ->assertSee($category->competition->name)
        ->assertTableActionVisible('operations', $scheduled)
        ->assertTableActionVisible('postpone', $scheduled);

    expect($cards->instance()->isCardView())->toBeTrue()
        ->and($cards->instance()->getTable()->getContentGrid())->not->toBeNull()
        ->and($cards->instance()->getTable()->getPollingInterval())->toBe('10s');

    $cards->assertSet('tableRecordsPerPage', 6);
    $cards->set('viewMode', 'bukan-mode')->assertSet('viewMode', 'tabel')->assertSet('tableRecordsPerPage', 10);

    $this->get('/lts/matches?tampilan=kartu')->assertOk()->assertSee('Skor sementara')->assertSee('Gamma');
    $this->get('/lts/matches')->assertOk()->assertDontSee('Skor sementara');
});

test('match monitor lives under the matches resource and the old monitor url redirects to it', function (): void {
    $actor = dqSuperadmin();
    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    expect(CompetitionMatchResource::shouldRegisterNavigation())->toBeTrue()
        ->and(CompetitionMatchResource::getNavigationLabel())->toBe('Match Monitor')
        ->and(CompetitionMatchResource::getNavigationGroup())->toBe('Kompetisi')
        ->and(file_exists(app_path('Filament/Lts/Pages/MatchMonitor.php')))->toBeFalse();

    $this->get('/lts/match-monitor')->assertRedirect('/lts/matches');
    $this->get('/lts/matches')->assertOk()->assertSee('Match Monitor');
});

test('the match list filters suggest options as soon as they are opened', function (): void {
    $category = dqCategory(CompetitionType::Tournament, CompetitionStatus::Registration);
    $actor = dqSuperadmin();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $table = Livewire::actingAs($actor, 'lts')->test(ListCompetitionMatches::class)->instance()->getTable();

    $competitionSelect = $table->getFilter('competition')->getSchemaComponents()[0];

    expect($competitionSelect->getOptions())->toContain($category->competition->name)
        ->and($competitionSelect->getSearchResults('tidak-ada-yang-cocok'))->toBe([]);

    foreach (['competition_group_id', 'competition_round_id', 'venue_id', 'age_group'] as $name) {
        expect($table->getFilter($name)->isPreloaded())->toBeTrue("filter {$name} harus menyarankan opsi");
    }
});
