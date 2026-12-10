<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum CompetitionStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Registration = 'registration';
    case Active = 'active';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Registration => 'Pendaftaran',
            self::Active => 'Berjalan',
            self::Completed => 'Selesai',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft, self::Cancelled => 'gray',
            self::Registration => 'info',
            self::Active => 'success',
            self::Completed => 'primary',
        };
    }

    public function nextStep(): ?self
    {
        return match ($this) {
            self::Draft => self::Registration,
            self::Registration => self::Active,
            self::Active => self::Completed,
            self::Completed, self::Cancelled => null,
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, match ($this) {
            self::Draft => [self::Registration, self::Cancelled],
            self::Registration => [self::Active, self::Cancelled],
            self::Active => [self::Completed, self::Cancelled],
            self::Completed, self::Cancelled => [],
        }, true);
    }
}
