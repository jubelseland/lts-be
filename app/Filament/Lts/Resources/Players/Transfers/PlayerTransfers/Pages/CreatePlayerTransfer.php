<?php

namespace App\Filament\Lts\Resources\Players\Transfers\PlayerTransfers\Pages;

use App\Filament\Lts\Resources\Players\Transfers\PlayerTransfers\PlayerTransferResource;
use App\Models\Club;
use App\Models\LtsUser;
use App\Models\Player;
use App\Services\PlayerTransferService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreatePlayerTransfer extends CreateRecord
{
    protected static string $resource = PlayerTransferResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $actor = auth('lts')->user();

        if (! $actor instanceof LtsUser) {
            throw new AuthorizationException;
        }

        $player = Player::query()->where('is_active', true)->whereKey($data['player_id'])->firstOrFail();
        $sourceMembership = $player->currentMembership;

        if ($sourceMembership === null) {
            throw ValidationException::withMessages(['player_id' => 'Pemain belum memiliki klub asal yang masih terbuka.']);
        }

        $destination = Club::query()->where('is_active', true)->whereKey($data['to_club_id'])->firstOrFail();

        return app(PlayerTransferService::class)->create(
            $player,
            $sourceMembership,
            $destination,
            (string) $data['effective_date'],
            $actor,
            $data['reason'] ?? null,
        );
    }
}
