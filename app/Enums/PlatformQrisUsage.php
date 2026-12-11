<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PlatformQrisUsage: string implements HasLabel
{
    case StudentBill = 'student_bill';
    case Subscription = 'subscription';

    public function getLabel(): string
    {
        return match ($this) {
            self::StudentBill => 'Tagihan siswa',
            self::Subscription => 'Langganan SSB',
        };
    }
}
