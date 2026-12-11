<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PaymentFeePurpose: string implements HasLabel
{
    case StudentBill = 'student_bill';
    case Competition = 'competition';
    case Subscription = 'subscription';

    public function getLabel(): string
    {
        return match ($this) {
            self::StudentBill => 'Tagihan siswa (siswa → SSB)',
            self::Competition => 'Kompetisi (SSB → LTS)',
            self::Subscription => 'Langganan SSB (SSB → Platform)',
        };
    }

    public function payerLabel(): string
    {
        return match ($this) {
            self::StudentBill => 'Siswa',
            self::Competition, self::Subscription => 'SSB',
        };
    }

    public function receiverLabel(): string
    {
        return match ($this) {
            self::StudentBill => 'SSB',
            self::Competition => 'LTS',
            self::Subscription => 'Platform',
        };
    }

    public function supportsTenantOverride(): bool
    {
        return $this === self::StudentBill;
    }

    public function sampleAmount(): int
    {
        return match ($this) {
            self::StudentBill => 150_000,
            self::Competition => 1_500_000,
            self::Subscription => 300_000,
        };
    }
}
