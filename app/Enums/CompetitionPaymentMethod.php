<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum CompetitionPaymentMethod: string implements HasLabel
{
    case Cash = 'cash';
    case BankTransfer = 'bank_transfer';
    case Qris = 'qris';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Cash => 'Tunai',
            self::BankTransfer => 'Transfer bank',
            self::Qris => 'QRIS Statis',
            self::Other => 'Lainnya',
        };
    }
}
