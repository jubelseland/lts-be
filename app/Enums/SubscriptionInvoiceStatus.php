<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SubscriptionInvoiceStatus: string implements HasColor, HasLabel
{
    case Open = 'open';
    case PendingVerification = 'pending_verification';
    case Paid = 'paid';
    case Cancelled = 'cancelled';

    /** An SSB has at most one invoice in these states. */
    public const array UNSETTLED = [self::Open, self::PendingVerification];

    public function getLabel(): string
    {
        return match ($this) {
            self::Open => 'Belum dibayar',
            self::PendingVerification => 'Menunggu verifikasi',
            self::Paid => 'Lunas',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Open => 'warning',
            self::PendingVerification => 'info',
            self::Paid => 'success',
            self::Cancelled => 'gray',
        };
    }
}
