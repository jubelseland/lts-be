<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum SubscriptionInvoiceType: string implements HasLabel
{
    case Renewal = 'renewal';
    case Upgrade = 'upgrade';

    public function getLabel(): string
    {
        return match ($this) {
            self::Renewal => 'Perpanjangan',
            self::Upgrade => 'Upgrade',
        };
    }
}
