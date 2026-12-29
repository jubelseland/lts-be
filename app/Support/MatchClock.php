<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

/**
 * Aturan waktu pertandingan: babak normal 2 × 45 menit dan extra time 2 × 15 menit.
 * Tambahan waktu (injury time) hanya tercatat pada menit terakhir tiap babak.
 */
class MatchClock
{
    public const REGULAR_TIME = 'regular_time';

    public const EXTRA_TIME_FIRST = 'extra_time_first';

    public const EXTRA_TIME_SECOND = 'extra_time_second';

    public const REGULAR_STOPPAGE_LIMIT = 15;

    public const EXTRA_TIME_STOPPAGE_LIMIT = 10;

    /** @var array<string, array{offset: int, length: int, label: string}> */
    public const PERIODS = [
        self::REGULAR_TIME => ['offset' => 0, 'length' => 90, 'label' => 'Waktu normal (menit 1–90)'],
        self::EXTRA_TIME_FIRST => ['offset' => 90, 'length' => 15, 'label' => 'Extra time babak 1 (menit 91–105)'],
        self::EXTRA_TIME_SECOND => ['offset' => 105, 'length' => 15, 'label' => 'Extra time babak 2 (menit 106–120)'],
    ];

    /** @return array<string, string> */
    public static function periodOptions(): array
    {
        return array_map(fn (array $period): string => $period['label'], self::PERIODS);
    }

    public static function isExtraTime(mixed $period): bool
    {
        return in_array($period, [self::EXTRA_TIME_FIRST, self::EXTRA_TIME_SECOND], true);
    }

    public static function periodLength(mixed $period): int
    {
        return self::PERIODS[self::normalizePeriod($period)]['length'];
    }

    public static function absoluteMinute(mixed $period, int $minute): int
    {
        return self::PERIODS[self::normalizePeriod($period)]['offset'] + $minute;
    }

    /**
     * Batas tambahan waktu untuk menit di dalam babak (bukan menit absolut), atau null jika menit itu bukan akhir babak.
     * Waktu normal: menit 45 dan 90 (maks. 15). Extra time: menit 15 tiap babak (maks. 10).
     */
    public static function stoppageLimitWithinPeriod(mixed $period, mixed $minute): ?int
    {
        if (! is_numeric($minute)) {
            return null;
        }

        $minute = (int) $minute;

        if (self::isExtraTime($period)) {
            return $minute === 15 ? self::EXTRA_TIME_STOPPAGE_LIMIT : null;
        }

        return in_array($minute, [45, 90], true) ? self::REGULAR_STOPPAGE_LIMIT : null;
    }

    /** Batas tambahan waktu untuk menit absolut (45, 90, 105, 120), atau null jika bukan akhir babak. */
    public static function stoppageLimit(int $absoluteMinute): ?int
    {
        return match ($absoluteMinute) {
            45, 90 => self::REGULAR_STOPPAGE_LIMIT,
            105, 120 => self::EXTRA_TIME_STOPPAGE_LIMIT,
            default => null,
        };
    }

    public static function stoppageRuleMessage(): string
    {
        return 'Tambahan waktu hanya untuk menit 45 dan 90 (maks. ' . self::REGULAR_STOPPAGE_LIMIT
            . ' menit) serta menit akhir extra time 105 dan 120 (maks. ' . self::EXTRA_TIME_STOPPAGE_LIMIT . ' menit).';
    }

    /**
     * Mengubah baris kejadian dari form (babak + menit di babak + tambahan) menjadi menit absolut yang disimpan.
     *
     * @param  array<string, mixed>  $event
     * @return array{minute: int, stoppage_minute: int|null}
     */
    public static function fromFormRow(array $event, bool $extraTimePlayed, string $errorKey): array
    {
        $period = $event['period'] ?? self::REGULAR_TIME;

        if (! array_key_exists((string) $period, self::PERIODS)) {
            throw ValidationException::withMessages([$errorKey => 'Babak kejadian yang dipilih tidak valid.']);
        }

        if (self::isExtraTime($period) && ! $extraTimePlayed) {
            throw ValidationException::withMessages([$errorKey => 'Kejadian di extra time memerlukan pilihan "Ada extra time" diaktifkan.']);
        }

        $minute = (int) ($event['minute'] ?? 0);
        $length = self::periodLength($period);

        if ($minute < 1 || $minute > $length) {
            throw ValidationException::withMessages([$errorKey => "Menit kejadian pada babak yang dipilih harus antara 1 dan {$length}."]);
        }

        $stoppage = filled($event['stoppage_minute'] ?? null) ? (int) $event['stoppage_minute'] : null;

        if ($stoppage !== null) {
            $limit = self::stoppageLimitWithinPeriod($period, $minute);

            if ($limit === null || $stoppage < 1 || $stoppage > $limit) {
                throw ValidationException::withMessages([$errorKey => self::stoppageRuleMessage()]);
            }
        }

        return ['minute' => self::absoluteMinute($period, $minute), 'stoppage_minute' => $stoppage];
    }

    private static function normalizePeriod(mixed $period): string
    {
        return is_string($period) && array_key_exists($period, self::PERIODS) ? $period : self::REGULAR_TIME;
    }
}
