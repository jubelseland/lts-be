<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Standardized football player positions for consistent competition roster data.
 */
enum FootballPosition: string implements HasLabel
{
    case Goalkeeper = 'goalkeeper';

    case CenterBack = 'center_back';
    case LeftBack = 'left_back';
    case RightBack = 'right_back';
    case LeftWingBack = 'left_wing_back';
    case RightWingBack = 'right_wing_back';
    case Sweeper = 'sweeper';
    case Defender = 'defender';

    case DefensiveMidfielder = 'defensive_midfielder';
    case CentralMidfielder = 'central_midfielder';
    case AttackingMidfielder = 'attacking_midfielder';
    case LeftMidfielder = 'left_midfielder';
    case RightMidfielder = 'right_midfielder';
    case Midfielder = 'midfielder';

    case LeftWinger = 'left_winger';
    case RightWinger = 'right_winger';
    case SecondStriker = 'second_striker';
    case CenterForward = 'center_forward';
    case Forward = 'forward';

    public function getLabel(): string
    {
        return match ($this) {
            self::Goalkeeper => 'GK — Penjaga Gawang (Kiper / Goalkeeper)',
            self::CenterBack => 'CB — Bek Tengah (Center Back)',
            self::LeftBack => 'LB — Bek Kiri (Left Back)',
            self::RightBack => 'RB — Bek Kanan (Right Back)',
            self::LeftWingBack => 'LWB — Bek Sayap Kiri (Left Wing Back)',
            self::RightWingBack => 'RWB — Bek Sayap Kanan (Right Wing Back)',
            self::Sweeper => 'SW — Libero / Penyapu (Sweeper)',
            self::Defender => 'DEF — Pemain Bertahan (Bek Umum)',
            self::DefensiveMidfielder => 'CDM — Gelandang Bertahan (Defensive Midfielder)',
            self::CentralMidfielder => 'CM — Gelandang Tengah (Central Midfielder)',
            self::AttackingMidfielder => 'CAM — Gelandang Serang (Attacking Midfielder)',
            self::LeftMidfielder => 'LM — Gelandang Sayap Kiri (Left Midfielder)',
            self::RightMidfielder => 'RM — Gelandang Sayap Kanan (Right Midfielder)',
            self::Midfielder => 'MID — Gelandang (Umum)',
            self::LeftWinger => 'LW — Penyerang Sayap Kiri (Left Winger)',
            self::RightWinger => 'RW — Penyerang Sayap Kanan (Right Winger)',
            self::SecondStriker => 'SS — Penyerang Lubang / Second Striker (CF)',
            self::CenterForward => 'ST — Penyerang Tengah / Striker (Center Forward)',
            self::Forward => 'FWD — Penyerang (Umum)',
        };
    }

    /**
     * Grouped options keyed by football line for Select dropdowns.
     *
     * @return array<string, array<string, string>>
     */
    public static function groupedOptions(): array
    {
        return [
            'Penjaga Gawang' => [
                self::Goalkeeper->value => self::Goalkeeper->getLabel(),
            ],
            'Pemain Bertahan (Bek)' => [
                self::CenterBack->value => self::CenterBack->getLabel(),
                self::LeftBack->value => self::LeftBack->getLabel(),
                self::RightBack->value => self::RightBack->getLabel(),
                self::LeftWingBack->value => self::LeftWingBack->getLabel(),
                self::RightWingBack->value => self::RightWingBack->getLabel(),
                self::Sweeper->value => self::Sweeper->getLabel(),
                self::Defender->value => self::Defender->getLabel(),
            ],
            'Gelandang' => [
                self::DefensiveMidfielder->value => self::DefensiveMidfielder->getLabel(),
                self::CentralMidfielder->value => self::CentralMidfielder->getLabel(),
                self::AttackingMidfielder->value => self::AttackingMidfielder->getLabel(),
                self::LeftMidfielder->value => self::LeftMidfielder->getLabel(),
                self::RightMidfielder->value => self::RightMidfielder->getLabel(),
                self::Midfielder->value => self::Midfielder->getLabel(),
            ],
            'Penyerang & Sayap' => [
                self::CenterForward->value => self::CenterForward->getLabel(),
                self::SecondStriker->value => self::SecondStriker->getLabel(),
                self::LeftWinger->value => self::LeftWinger->getLabel(),
                self::RightWinger->value => self::RightWinger->getLabel(),
                self::Forward->value => self::Forward->getLabel(),
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $case): string => $case->value,
            self::cases(),
        );
    }

    public static function labelFor(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return self::tryFrom($value)?->getLabel();
    }

    /**
     * Find enum values whose raw key or human label matches a search term.
     *
     * @return list<string>
     */
    public static function matchingValues(string $search): array
    {
        $needle = mb_strtolower(trim($search));

        if ($needle === '') {
            return [];
        }

        $matches = [];

        foreach (self::cases() as $case) {
            if (str_contains(mb_strtolower($case->value), $needle) || str_contains(mb_strtolower($case->getLabel()), $needle)) {
                $matches[] = $case->value;
            }
        }

        return $matches;
    }
}
