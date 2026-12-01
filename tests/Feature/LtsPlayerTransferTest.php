<?php

use App\Enums\CompetitionStatus;
use App\Enums\PlayerTransferStatus;
use App\Filament\Lts\Resources\Players\Transfers\PlayerTransfers\Pages\CreatePlayerTransfer;
use App\Filament\Lts\Resources\Players\Transfers\PlayerTransfers\Pages\ListPlayerTransfers;
use App\Models\Club;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\Player;
use App\Models\PlayerClubMembership;
use App\Models\PlayerTransfer;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\CompetitionLifecycleService;
use App\Services\CompetitionMatchService;
use App\Services\CompetitionRosterService;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\PlayerClubMembershipService;
use App\Services\PlayerTransferService;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

test('player transfer request stores a pending audit record against the open source membership', function (): void {
    [$player, $sourceClub, $destinationClub, $membership, $actor] = task20TransferContext();

    $transfer = app(PlayerTransferService::class)->create($player, $membership, $destinationClub, today()->addDays(5), $actor, 'Pindah domisili');

    expect($transfer->status)->toBe(PlayerTransferStatus::Pending)
        ->and($transfer->player_id)->toBe($player->getKey())
        ->and($transfer->from_membership_id)->toBe($membership->getKey())
        ->and($transfer->to_club_id)->toBe($destinationClub->getKey())
        ->and($player->fresh()->currentMembership->club->is($sourceClub))->toBeTrue();
});

test('player transfer rejects same club inactive club and inactive player', function (): void {
    [$player, $sourceClub, $destinationClub, $membership, $actor] = task20TransferContext();
    $service = app(PlayerTransferService::class);

    expect(fn () => $service->create($player, $membership, $sourceClub, today()->addDay(), $actor))
        ->toThrow(ValidationException::class);

    $inactiveClub = Club::factory()->create(['is_active' => false]);
    expect(fn () => $service->create($player, $membership, $inactiveClub, today()->addDay(), $actor))
        ->toThrow(ValidationException::class);

    $player->update(['is_active' => false]);
    expect(fn () => $service->create($player, $membership, $destinationClub, today()->addDay(), $actor))
        ->toThrow(ValidationException::class);
});

test('player transfer requires the players open membership and rejects historical or foreign memberships', function (): void {
    [$player, $sourceClub, $destinationClub, $membership, $actor] = task20TransferContext();
    $anotherPlayer = Player::factory()->create();
    $foreignMembership = app(PlayerClubMembershipService::class)->start($anotherPlayer, Club::factory()->create(), today()->subDays(30));
    $service = app(PlayerTransferService::class);

    expect(fn () => $service->create($player, $foreignMembership, $destinationClub, today()->addDay(), $actor))
        ->toThrow(ValidationException::class);

    app(PlayerClubMembershipService::class)->end($membership, today()->subDay());
    $historicalMembership = $player->memberships()->whereKey($membership->getKey())->firstOrFail();

    expect(fn () => $service->create($player, $historicalMembership, $destinationClub, today()->addDay(), $actor))
        ->toThrow(ValidationException::class);
});

test('player transfer service requires players.manage for direct mutations', function (): void {
    [$player, , $destinationClub, $membership, $manager] = task20TransferContext();
    $viewer = task20TransferUserWithPermissions('players.view');
    $service = app(PlayerTransferService::class);
    $transfer = $service->create($player, $membership, $destinationClub, today()->addDay(), $manager);

    expect(fn () => $service->create($player, $membership, Club::factory()->create(), today()->addDays(2), $viewer))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => $service->approve($transfer, $viewer))->toThrow(AuthorizationException::class)
        ->and(fn () => $service->reject($transfer, 'Alasan uji akses', $viewer))->toThrow(AuthorizationException::class)
        ->and(fn () => $service->cancel($transfer, 'Alasan uji akses', $viewer))->toThrow(AuthorizationException::class);
});

test('only one pending transfer is allowed per player and terminal decisions allow a new request', function (): void {
    [$player, , $destinationClub, $membership, $actor] = task20TransferContext();
    $service = app(PlayerTransferService::class);
    $first = $service->create($player, $membership, $destinationClub, today()->addDays(5), $actor);
    $anotherClub = Club::factory()->create();

    expect(fn () => $service->create($player, $membership, $anotherClub, today()->addDays(6), $actor))
        ->toThrow(ValidationException::class);

    $service->reject($first, 'Tidak memenuhi kebijakan', $actor);
    $next = $service->create($player, $membership, $anotherClub, today()->addDays(6), $actor);

    expect($next->status)->toBe(PlayerTransferStatus::Pending)
        ->and(PlayerTransfer::query()->where('player_id', $player->getKey())->where('status', PlayerTransferStatus::Pending)->count())->toBe(1);
});

test('effective transfer date must be after source membership start and may be in the future', function (): void {
    [$player, , $destinationClub, $membership, $actor] = task20TransferContext();
    $service = app(PlayerTransferService::class);

    expect(fn () => $service->create($player, $membership, $destinationClub, $membership->started_at, $actor))
        ->toThrow(ValidationException::class);

    $futureDate = today()->addMonth()->toDateString();
    $transfer = $service->create($player, $membership, $destinationClub, $futureDate, $actor);
    $approved = $service->approve($transfer, $actor);
    $newMembership = PlayerClubMembership::query()->findOrFail($approved->resulting_membership_id);

    expect($approved->status)->toBe(PlayerTransferStatus::Approved)
        ->and($membership->fresh()->ended_at->toDateString())->toBe(today()->addMonth()->subDay()->toDateString())
        ->and($newMembership->started_at->toDateString())->toBe($futureDate)
        ->and($newMembership->ended_at)->toBeNull();
});

test('transfer approval atomically closes source and creates the resulting destination membership', function (): void {
    [$player, , $destinationClub, $membership, $actor] = task20TransferContext();
    $transfer = app(PlayerTransferService::class)->create($player, $membership, $destinationClub, today()->addDay(), $actor);

    $approved = app(PlayerTransferService::class)->approve($transfer, $actor);
    $resultingMembership = PlayerClubMembership::query()->findOrFail($approved->resulting_membership_id);

    expect($approved->status)->toBe(PlayerTransferStatus::Approved)
        ->and($approved->reviewed_by_lts_user_id)->toBe($actor->getKey())
        ->and($approved->reviewed_at)->not->toBeNull()
        ->and($membership->fresh()->ended_at->toDateString())->toBe(today()->toDateString())
        ->and($resultingMembership->player_id)->toBe($player->getKey())
        ->and($resultingMembership->club_id)->toBe($destinationClub->getKey())
        ->and($resultingMembership->started_at->toDateString())->toBe(today()->addDay()->toDateString());
});

test('destination membership failure rolls back source closure and leaves transfer pending', function (): void {
    [$player, , $destinationClub, $membership, $actor] = task20TransferContext();
    $transfer = app(PlayerTransferService::class)->create($player, $membership, $destinationClub, today()->addDay(), $actor);
    $destinationClubId = (string) $destinationClub->getKey();
    $injectedFailure = false;

    PlayerClubMembership::creating(function (PlayerClubMembership $creatingMembership) use ($destinationClubId, &$injectedFailure): void {
        if ((string) $creatingMembership->club_id === $destinationClubId && ! $injectedFailure) {
            $injectedFailure = true;

            throw new RuntimeException('Simulated membership insert failure.');
        }
    });

    expect(fn () => app(PlayerTransferService::class)->approve($transfer, $actor))
        ->toThrow(RuntimeException::class, 'Simulated membership insert failure.');

    expect($injectedFailure)->toBeTrue()
        ->and($membership->fresh()->ended_at)->toBeNull()
        ->and(PlayerClubMembership::query()->where('player_id', $player->getKey())->count())->toBe(1)
        ->and($transfer->fresh()->status)->toBe(PlayerTransferStatus::Pending);
});

test('reject and cancel require reasons and leave memberships unchanged', function (): void {
    [$player, , $destinationClub, $membership, $actor] = task20TransferContext();
    $service = app(PlayerTransferService::class);
    $rejected = $service->create($player, $membership, $destinationClub, today()->addDays(5), $actor);

    expect(fn () => $service->reject($rejected, ' ', $actor))->toThrow(ValidationException::class);
    $service->reject($rejected, 'Dokumen belum lengkap', $actor);
    $cancelled = $service->create($player, $membership, Club::factory()->create(), today()->addDays(6), $actor);

    expect(fn () => $service->cancel($cancelled, '', $actor))->toThrow(ValidationException::class);
    $service->cancel($cancelled, 'Permintaan ditarik', $actor);

    expect($rejected->fresh()->status)->toBe(PlayerTransferStatus::Rejected)
        ->and($rejected->fresh()->rejection_reason)->toBe('Dokumen belum lengkap')
        ->and($cancelled->fresh()->status)->toBe(PlayerTransferStatus::Cancelled)
        ->and($cancelled->fresh()->cancellation_reason)->toBe('Permintaan ditarik')
        ->and($membership->fresh()->ended_at)->toBeNull()
        ->and($player->fresh()->memberships)->toHaveCount(1);
});

test('approved transfer is terminal and transfer rows cannot be deleted', function (): void {
    [$player, , $destinationClub, $membership, $actor] = task20TransferContext();
    $service = app(PlayerTransferService::class);
    $transfer = $service->create($player, $membership, $destinationClub, today()->addDay(), $actor);
    $approved = $service->approve($transfer, $actor);

    expect(fn () => $service->reject($approved, 'Ubah keputusan', $actor))->toThrow(ValidationException::class)
        ->and(fn () => $service->cancel($approved, 'Batalkan', $actor))->toThrow(ValidationException::class)
        ->and(fn () => $approved->delete())->toThrow(ValidationException::class);
});

test('transfer does not rewrite verified roster or historical match participant references', function (): void {
    [$player, $sourceClub, $destinationClub, $membership, $actor] = task20TransferContext();
    $competition = Competition::factory()->create();
    app(CompetitionLifecycleService::class)->transition($competition, CompetitionStatus::Registration);
    $category = CompetitionCategory::factory()->for($competition)->create();
    $entryLifecycle = app(CompetitionEntryLifecycleService::class);
    $entry = $entryLifecycle->createDraft($competition, $category, $sourceClub, 'Historical Team');
    $entryLifecycle->submit($entry);
    $entryLifecycle->startReview($entry);
    $entryLifecycle->approve($entry, $actor);
    $roster = app(CompetitionRosterService::class)->add($entry, $player, $actor);
    $roster = app(CompetitionRosterService::class)->verify($roster, $actor);
    $away = $entryLifecycle->createDraft($competition, $category, Club::factory()->create(), 'Other Historical Team');
    $entryLifecycle->submit($away);
    $entryLifecycle->startReview($away);
    $entryLifecycle->approve($away, $actor);
    $match = app(CompetitionMatchService::class)->createDraft(
        $category,
        1,
        null,
        null,
        ['source_type' => 'direct', 'entry_id' => $entry->getKey()],
        ['source_type' => 'direct', 'entry_id' => $away->getKey()],
        $actor,
    );
    $eventId = (string) Str::uuid();
    $statisticId = (string) Str::uuid();
    DB::table('match_events')->insert([
        'id' => $eventId,
        'competition_match_id' => $match->getKey(),
        'competition_entry_id' => $entry->getKey(),
        'type' => 'goal',
        'primary_competition_roster_id' => $roster->getKey(),
        'secondary_competition_roster_id' => null,
        'minute' => 12,
        'stoppage_minute' => null,
        'sequence_number' => 1,
        'notes' => null,
        'created_by_lts_user_id' => $actor->getKey(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('competition_player_statistics')->insert([
        'id' => $statisticId,
        'competition_category_id' => $category->getKey(),
        'competition_roster_id' => $roster->getKey(),
        'appearances' => 1,
        'starts' => 1,
        'substitute_appearances' => 0,
        'goals' => 1,
        'own_goals' => 0,
        'yellow_cards' => 0,
        'second_yellow_reds' => 0,
        'straight_red_cards' => 0,
        'rebuilt_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $transfer = app(PlayerTransferService::class)->create($player, $membership, $destinationClub, today()->addDay(), $actor);
    app(PlayerTransferService::class)->approve($transfer, $actor);

    expect($roster->fresh()->verified_club_membership_id)->toBe($membership->getKey())
        ->and($match->fresh()->home_entry_id)->toBe($entry->getKey())
        ->and($roster->fresh()->entry->club_id)->toBe($sourceClub->getKey())
        ->and(DB::table('match_events')->where('id', $eventId)->value('primary_competition_roster_id'))->toBe($roster->getKey())
        ->and(DB::table('competition_player_statistics')->where('id', $statisticId)->value('goals'))->toBe(1)
        ->and(DB::table('competition_player_statistics')->where('id', $statisticId)->value('competition_roster_id'))->toBe($roster->getKey());
});

test('transfer resource is absent from LTS routes while transfer components remain permission-aware', function (): void {
    $viewer = task20TransferUserWithPermissions('players.view');
    $manager = task20TransferUserWithPermissions('players.view', 'players.manage');

    $this->actingAs($viewer, 'lts')->get('/lts/player-transfers')->assertNotFound();
    $this->actingAs($viewer, 'lts')->get('/lts/player-transfers/create')->assertNotFound();

    Filament::setCurrentPanel(Filament::getPanel('lts'));
    Livewire::actingAs($viewer, 'lts')->test(ListPlayerTransfers::class)->assertTableColumnExists('status');
    Livewire::actingAs($manager, 'lts')->test(CreatePlayerTransfer::class)
        ->assertFormFieldExists('player_id')
        ->assertFormFieldExists('to_club_id')
        ->assertFormFieldExists('effective_date');
});

test('transfer resource routes are absent from every panel', function (): void {
    $manager = task20TransferUserWithPermissions('players.view', 'players.manage');

    $this->actingAs($manager, 'lts')->get('/lts/player-transfers/create')->assertNotFound();
    $this->actingAs($manager, 'lts')->get('/platform/player-transfers')->assertNotFound();
    $this->actingAs($manager, 'lts')->get('/app/player-transfers')->assertNotFound();
});

/** @return array{Player, Club, Club, PlayerClubMembership, LtsUser} */
function task20TransferContext(): array
{
    $player = Player::factory()->create();
    $sourceClub = Club::factory()->create();
    $destinationClub = Club::factory()->create();
    $membership = app(PlayerClubMembershipService::class)->start($player, $sourceClub, today()->subDays(10));
    $actor = task20TransferUserWithPermissions('players.view', 'players.manage', 'entries.manage', 'matches.manage', 'rosters.manage', 'rosters.verify');

    return [$player, $sourceClub, $destinationClub, $membership, $actor];
}

function task20TransferUserWithPermissions(string ...$permissions): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $user = LtsUser::factory()->create();
    $role = LtsRole::factory()->create();
    $role->permissions()->attach(LtsPermission::query()->whereIn('key', $permissions)->pluck('id')->all());
    $user->roles()->attach($role->getKey());

    return $user;
}
