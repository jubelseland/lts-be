<?php

namespace App\Services;

use App\Models\Club;
use App\Models\Player;
use App\Models\PlayerClubMembership;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PlayerClubMembershipService
{
    public function start(Player $player, Club $club, CarbonInterface | string $startedAt, ?string $notes = null): PlayerClubMembership
    {
        return DB::transaction(function () use ($player, $club, $startedAt, $notes): PlayerClubMembership {
            $lockedPlayer = Player::query()->lockForUpdate()->whereKey($player->getKey())->firstOrFail();
            $start = CarbonImmutable::parse($startedAt)->toDateString();

            if ($this->hasOverlap($lockedPlayer, $start, null)) {
                throw ValidationException::withMessages(['started_at' => 'Riwayat keanggotaan klub pemain tidak boleh tumpang tindih.']);
            }

            return $lockedPlayer->memberships()->create([
                'club_id' => $club->getKey(),
                'started_at' => $start,
                'ended_at' => null,
                'notes' => $notes,
            ])->load('club');
        });
    }

    public function end(PlayerClubMembership $membership, CarbonInterface | string $endedAt): PlayerClubMembership
    {
        return DB::transaction(function () use ($membership, $endedAt): PlayerClubMembership {
            $player = Player::query()->lockForUpdate()->whereKey($membership->player_id)->firstOrFail();
            $lockedMembership = $player->memberships()->lockForUpdate()->whereKey($membership->getKey())->firstOrFail();
            $end = CarbonImmutable::parse($endedAt)->toDateString();

            if ($end < $lockedMembership->started_at->toDateString()
                || $this->hasOverlap($player, $lockedMembership->started_at->toDateString(), $end, $lockedMembership->getKey())) {
                throw ValidationException::withMessages(['ended_at' => 'Tanggal akhir bertentangan dengan riwayat keanggotaan lainnya.']);
            }

            $lockedMembership->ended_at = CarbonImmutable::parse($end);
            $lockedMembership->save();

            return $lockedMembership->load('club');
        });
    }

    public function correctDates(
        PlayerClubMembership $membership,
        CarbonInterface | string $startedAt,
        CarbonInterface | string | null $endedAt,
        ?string $notes = null,
    ): PlayerClubMembership {
        return DB::transaction(function () use ($membership, $startedAt, $endedAt, $notes): PlayerClubMembership {
            $player = Player::query()->lockForUpdate()->whereKey($membership->player_id)->firstOrFail();
            $lockedMembership = $player->memberships()->lockForUpdate()->whereKey($membership->getKey())->firstOrFail();
            $start = CarbonImmutable::parse($startedAt)->toDateString();
            $end = $endedAt === null ? null : CarbonImmutable::parse($endedAt)->toDateString();

            if (($end !== null && $end < $start) || $this->hasOverlap($player, $start, $end, $lockedMembership->getKey())) {
                throw ValidationException::withMessages(['started_at' => 'Perbaikan tanggal bertentangan dengan riwayat keanggotaan lainnya.']);
            }

            $lockedMembership->fill(['started_at' => $start, 'ended_at' => $end, 'notes' => $notes]);
            $lockedMembership->save();

            return $lockedMembership->load('club');
        });
    }

    public function transfer(
        Player $player,
        PlayerClubMembership $sourceMembership,
        Club $destinationClub,
        CarbonInterface | string $effectiveDate,
        ?string $notes = null,
    ): PlayerClubMembership {
        return DB::transaction(function () use ($player, $sourceMembership, $destinationClub, $effectiveDate, $notes): PlayerClubMembership {
            $lockedPlayer = Player::query()->lockForUpdate()->whereKey($player->getKey())->firstOrFail();
            $lockedSource = PlayerClubMembership::query()->where('player_id', $lockedPlayer->getKey())
                ->lockForUpdate()->whereKey($sourceMembership->getKey())->firstOrFail();
            $lockedDestination = Club::query()->lockForUpdate()->whereKey($destinationClub->getKey())->firstOrFail();
            $effective = CarbonImmutable::parse($effectiveDate)->toDateString();

            if (! $lockedPlayer->is_active) {
                throw ValidationException::withMessages(['player_id' => 'Pemain tidak aktif tidak dapat dipindahkan.']);
            }

            if ($lockedSource->ended_at !== null || $lockedSource->player_id !== $lockedPlayer->getKey()
                || $lockedPlayer->memberships()->whereNull('ended_at')->value('id') !== $lockedSource->getKey()) {
                throw ValidationException::withMessages(['from_membership_id' => 'Transfer harus berasal dari keanggotaan klub pemain yang masih terbuka.']);
            }

            if (! $lockedDestination->is_active) {
                throw ValidationException::withMessages(['to_club_id' => 'Klub tujuan tidak aktif.']);
            }

            if ($lockedSource->club_id === $lockedDestination->getKey()) {
                throw ValidationException::withMessages(['to_club_id' => 'Klub tujuan harus berbeda dari klub asal.']);
            }

            if ($effective <= $lockedSource->started_at->toDateString()) {
                throw ValidationException::withMessages(['effective_date' => 'Tanggal efektif harus setelah tanggal mulai keanggotaan klub asal.']);
            }

            $oldMembershipEnd = CarbonImmutable::parse($effective)->subDay()->toDateString();

            if ($this->hasOverlap($lockedPlayer, $lockedSource->started_at->toDateString(), $oldMembershipEnd, $lockedSource->getKey())
                || $this->hasOverlap($lockedPlayer, $effective, null, $lockedSource->getKey())) {
                throw ValidationException::withMessages(['effective_date' => 'Tanggal efektif bertentangan dengan riwayat keanggotaan pemain lainnya.']);
            }

            $lockedSource->ended_at = CarbonImmutable::parse($oldMembershipEnd);
            $lockedSource->save();

            return $lockedPlayer->memberships()->create([
                'club_id' => $lockedDestination->getKey(),
                'started_at' => $effective,
                'ended_at' => null,
                'notes' => $notes,
            ])->load('club');
        });
    }

    private function hasOverlap(Player $player, string $startsAt, ?string $endsAt, ?string $exceptId = null): bool
    {
        return $player->memberships()
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->whereDate('started_at', '<=', $endsAt ?? '9999-12-31')
            ->where(function ($query) use ($startsAt): void {
                $query->whereNull('ended_at')->orWhereDate('ended_at', '>=', $startsAt);
            })
            ->exists();
    }
}
