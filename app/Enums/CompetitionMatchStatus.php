<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum CompetitionMatchStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Postponed = 'postponed';
    case Cancelled = 'cancelled';
    case Live = 'live';
    case AwaitingResult = 'awaiting_result';
    case Completed = 'completed';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Scheduled, self::Cancelled],
            self::Scheduled => [self::Live, self::Postponed, self::Cancelled],
            self::Postponed => [self::Scheduled, self::Cancelled],
            self::Live => [self::AwaitingResult],
            self::Cancelled => [],
            self::AwaitingResult => [self::Completed],
            self::Completed => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Scheduled => 'Terjadwal',
            self::Postponed => 'Ditunda',
            self::Cancelled => 'Dibatalkan',
            self::Live => 'Live / Sedang Berlangsung',
            self::AwaitingResult => 'Menunggu Hasil',
            self::Completed => 'Selesai',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Scheduled => 'success',
            self::Postponed => 'warning',
            self::Cancelled => 'danger',
            self::Live => 'danger',
            self::AwaitingResult => 'info',
            self::Completed => 'success',
        };
    }
}
