<?php

namespace App\Support;

use App\Exceptions\ApiException;
use App\Models\User;
use App\Services\SsbWithdrawalService;
use Closure;
use Filament\Notifications\Notification;

/**
 * Permission and error handling shared by the Dompet Digital screens of the SSB panel.
 */
final class SsbWalletAccess
{
    public static function canManage(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(SsbWithdrawalService::class)->canManage($user);
    }

    public static function actor(): User
    {
        $user = auth()->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }

    public static function guarded(Closure $callback): void
    {
        try {
            $callback();
        } catch (ApiException $exception) {
            Notification::make()->danger()->title('Tidak dapat memproses permintaan')->body($exception->getMessage())->send();
        }
    }
}
