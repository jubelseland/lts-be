<?php

namespace App\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/** When an upgrade takes effect. A downgrade always waits for the next period. */
enum PlanChangeTiming: string implements HasDescription, HasLabel
{
    case Immediately = 'immediately';
    case Scheduled = 'scheduled';

    /** Reads a form state, which may hold the case or its value. Anything else means right away. */
    public static function fromState(mixed $state): self
    {
        return match (true) {
            $state instanceof self => $state,
            is_string($state) => self::tryFrom($state) ?? self::Immediately,
            default => self::Immediately,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Immediately => 'Langsung ganti',
            self::Scheduled => 'Jadwalkan',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Immediately => 'Bayar sekarang. Paket baru aktif setelah pembayaran disetujui, sisa hari paket lama hangus.',
            self::Scheduled => 'Tanpa bayar sekarang. Paket baru berlaku setelah masa aktif sekarang habis.',
        };
    }
}
