<?php

namespace App\Services;

use App\Enums\PlayerTransferStatus;
use App\Models\Club;
use App\Models\LtsUser;
use App\Models\Player;
use App\Models\PlayerClubMembership;
use App\Models\PlayerTransfer;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PlayerTransferService
{
    public function __construct(private readonly PlayerClubMembershipService $memberships) {}

    public function create(
        Player $player,
        PlayerClubMembership $sourceMembership,
        Club $destinationClub,
        CarbonInterface | string $effectiveDate,
        LtsUser $actor,
        ?string $reason = null,
    ): PlayerTransfer {
        $this->authorizeManage($actor);
        $effective = $this->dateString($effectiveDate);

        try {
            return DB::transaction(function () use ($player, $sourceMembership, $destinationClub, $effective, $actor, $reason): PlayerTransfer {
                $lockedPlayer = Player::query()->lockForUpdate()->whereKey($player->getKey())->firstOrFail();
                $lockedSource = PlayerClubMembership::query()->lockForUpdate()->whereKey($sourceMembership->getKey())->firstOrFail();
                $lockedDestination = Club::query()->lockForUpdate()->whereKey($destinationClub->getKey())->firstOrFail();

                $this->validateRequest($lockedPlayer, $lockedSource, $lockedDestination, $effective);

                if (PlayerTransfer::query()->where('player_id', $lockedPlayer->getKey())
                    ->where('status', PlayerTransferStatus::Pending)->exists()) {
                    throw ValidationException::withMessages(['player_id' => 'Pemain sudah memiliki permintaan transfer yang menunggu keputusan.']);
                }

                return PlayerTransfer::query()->create([
                    'player_id' => $lockedPlayer->getKey(),
                    'from_membership_id' => $lockedSource->getKey(),
                    'to_club_id' => $lockedDestination->getKey(),
                    'effective_date' => $effective,
                    'reason' => $reason,
                    'requested_by_lts_user_id' => $actor->getKey(),
                ]);
            });
        } catch (QueryException $exception) {
            if (str_contains($exception->getMessage(), 'player_transfers_one_pending_per_player')) {
                throw ValidationException::withMessages(['player_id' => 'Pemain sudah memiliki permintaan transfer yang menunggu keputusan.']);
            }

            throw $exception;
        }
    }

    public function approve(PlayerTransfer $transfer, LtsUser $actor): PlayerTransfer
    {
        $this->authorizeManage($actor);
        $playerId = (string) PlayerTransfer::query()->whereKey($transfer->getKey())->valueOrFail('player_id');

        return DB::transaction(function () use ($transfer, $actor, $playerId): PlayerTransfer {
            $player = Player::query()->lockForUpdate()->whereKey($playerId)->firstOrFail();
            $locked = PlayerTransfer::query()->lockForUpdate()->where('player_id', $player->getKey())->whereKey($transfer->getKey())->firstOrFail();
            $this->ensurePending($locked);
            $source = PlayerClubMembership::query()->where('player_id', $player->getKey())
                ->lockForUpdate()->whereKey($locked->from_membership_id)->firstOrFail();
            $destination = Club::query()->lockForUpdate()->whereKey($locked->to_club_id)->firstOrFail();

            $this->validateRequest($player, $source, $destination, $locked->effective_date->toDateString());
            $resultingMembership = $this->memberships->transfer(
                $player,
                $source,
                $destination,
                $locked->effective_date,
                $locked->reason,
            );

            $locked->forceFill([
                'status' => PlayerTransferStatus::Approved,
                'reviewed_at' => now(),
                'reviewed_by_lts_user_id' => $actor->getKey(),
                'resulting_membership_id' => $resultingMembership->getKey(),
            ]);
            $locked->authorizeLifecycleTransition();
            $locked->save();

            return $locked->refresh();
        });
    }

    public function reject(PlayerTransfer $transfer, string $reason, LtsUser $actor): PlayerTransfer
    {
        $this->authorizeManage($actor);
        $reason = $this->requiredReason($reason, 'rejection_reason');

        return $this->decide($transfer, $actor, PlayerTransferStatus::Rejected, [
            'reviewed_at' => now(),
            'reviewed_by_lts_user_id' => $actor->getKey(),
            'rejection_reason' => $reason,
        ]);
    }

    public function cancel(PlayerTransfer $transfer, string $reason, LtsUser $actor): PlayerTransfer
    {
        $this->authorizeManage($actor);
        $reason = $this->requiredReason($reason, 'cancellation_reason');

        return $this->decide($transfer, $actor, PlayerTransferStatus::Cancelled, [
            'cancelled_at' => now(),
            'cancelled_by_lts_user_id' => $actor->getKey(),
            'cancellation_reason' => $reason,
        ]);
    }

    /** @param array<string, mixed> $audit */
    private function decide(PlayerTransfer $transfer, LtsUser $actor, PlayerTransferStatus $status, array $audit): PlayerTransfer
    {
        $playerId = (string) PlayerTransfer::query()->whereKey($transfer->getKey())->valueOrFail('player_id');

        return DB::transaction(function () use ($transfer, $status, $audit, $playerId): PlayerTransfer {
            Player::query()->lockForUpdate()->whereKey($playerId)->firstOrFail();
            $locked = PlayerTransfer::query()->where('player_id', $playerId)->lockForUpdate()->whereKey($transfer->getKey())->firstOrFail();
            $this->ensurePending($locked);
            $locked->forceFill(['status' => $status, ...$audit]);
            $locked->authorizeLifecycleTransition();
            $locked->save();

            return $locked->refresh();
        });
    }

    private function validateRequest(Player $player, PlayerClubMembership $source, Club $destination, string $effectiveDate): void
    {
        if (! $player->is_active) {
            throw ValidationException::withMessages(['player_id' => 'Pemain tidak aktif tidak dapat dipindahkan.']);
        }

        if ($source->player_id !== $player->getKey() || $source->ended_at !== null
            || $player->memberships()->whereNull('ended_at')->value('id') !== $source->getKey()) {
            throw ValidationException::withMessages(['from_membership_id' => 'Pilih keanggotaan klub pemain yang masih terbuka.']);
        }

        if (! $destination->is_active) {
            throw ValidationException::withMessages(['to_club_id' => 'Klub tujuan tidak aktif.']);
        }

        if ($source->club_id === $destination->getKey()) {
            throw ValidationException::withMessages(['to_club_id' => 'Klub tujuan harus berbeda dari klub asal.']);
        }

        if ($effectiveDate <= $source->started_at->toDateString()) {
            throw ValidationException::withMessages(['effective_date' => 'Tanggal efektif harus setelah tanggal mulai keanggotaan klub asal.']);
        }
    }

    private function ensurePending(PlayerTransfer $transfer): void
    {
        if ($transfer->status !== PlayerTransferStatus::Pending) {
            throw ValidationException::withMessages(['status' => 'Permintaan transfer sudah diputuskan dan tidak dapat diproses kembali.']);
        }
    }

    private function dateString(CarbonInterface | string $date): string
    {
        if (is_string($date)) {
            validator(['effective_date' => $date], ['effective_date' => ['required', 'date_format:Y-m-d']])->validate();
        }

        return CarbonImmutable::parse($date)->toDateString();
    }

    private function requiredReason(string $reason, string $field): string
    {
        $reason = trim($reason);

        if (mb_strlen($reason) < 3) {
            throw ValidationException::withMessages([$field => 'Alasan wajib diisi minimal 3 karakter.']);
        }

        return $reason;
    }

    private function authorizeManage(LtsUser $actor): void
    {
        if (! $actor->is_active || ! $actor->hasPermission('players.manage')) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk mengelola transfer pemain.');
        }
    }
}
