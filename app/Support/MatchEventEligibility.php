<?php

namespace App\Support;

use App\Enums\MatchEventType;
use App\Enums\MatchLineupRole;
use App\Models\CompetitionMatch;
use BackedEnum;

/**
 * Keadaan pemain tepat sebelum satu kejadian, dipakai untuk menyaring pilihan di form kejadian.
 * Penolakan yang mengikat tetap dilakukan oleh MatchPlayerStateService saat disimpan.
 */
class MatchEventEligibility
{
    /**
     * Dihitung dari kronologi tersimpan ditambah baris lain di form yang terjadi lebih dulu.
     * Baris yang menitnya belum diisi dianggap terjadi paling akhir.
     *
     * @param  array<array-key, mixed>  $rows
     * @return array{on_field: array<string, true>, booked: array<string, true>, sent_off: array<string, true>}
     */
    public static function before(CompetitionMatch $match, array $rows, string $currentKey): array
    {
        $match->loadMissing(['lineups', 'events']);

        $timeline = [];
        $current = [PHP_INT_MAX, 0, PHP_INT_MAX];
        $position = 0;

        foreach ($match->events as $event) {
            $timeline[] = [
                'order' => [$event->minute, (int) $event->stoppage_minute, -1, $event->sequence_number],
                'type' => $event->type,
                'primary' => (string) $event->primary_competition_roster_id,
                'secondary' => (string) $event->secondary_competition_roster_id,
            ];
        }

        foreach ($rows as $key => $row) {
            if (! is_array($row)) {
                continue;
            }

            $order = [self::minuteOf($row), (int) ($row['stoppage_minute'] ?? 0), $position++];

            if ((string) $key === $currentKey) {
                $current = $order;

                continue;
            }

            $type = $row['type'] ?? null;
            $timeline[] = [
                'order' => [...$order, 0],
                'type' => $type instanceof BackedEnum ? $type : MatchEventType::tryFrom((string) $type),
                'primary' => (string) ($row['competition_roster_id'] ?? ''),
                'secondary' => (string) ($row['secondary_competition_roster_id'] ?? ''),
            ];
        }

        usort($timeline, fn (array $first, array $second): int => $first['order'] <=> $second['order']);

        $state = ['on_field' => [], 'booked' => [], 'sent_off' => []];

        foreach ($match->lineups as $lineup) {
            if ($lineup->role === MatchLineupRole::Starter) {
                $state['on_field'][(string) $lineup->competition_roster_id] = true;
            }
        }

        foreach ($timeline as $item) {
            [$minute, $stoppage, $itemPosition] = $item['order'];
            $primary = $item['primary'];

            if ([$minute, $stoppage, $itemPosition] >= $current || $primary === '') {
                continue;
            }

            if ($item['type'] === MatchEventType::YellowCard) {
                $state['booked'][$primary] = true;
            }

            if (in_array($item['type'], [MatchEventType::SecondYellowRed, MatchEventType::RedCard], true)) {
                $state['sent_off'][$primary] = true;
                unset($state['on_field'][$primary]);
            }

            if ($item['type'] === MatchEventType::Substitution && $item['secondary'] !== '') {
                unset($state['on_field'][$primary]);
                $state['on_field'][$item['secondary']] = true;
            }
        }

        return $state;
    }

    /** @param array<string, mixed> $row */
    private static function minuteOf(array $row): int
    {
        if (blank($row['minute'] ?? null)) {
            return PHP_INT_MAX;
        }

        return (MatchResultFormSupport::PERIOD_OFFSETS[$row['period'] ?? 'regular_time'] ?? 0) + (int) $row['minute'];
    }
}
