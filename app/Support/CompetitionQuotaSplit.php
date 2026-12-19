<?php

namespace App\Support;

/**
 * How the qualifiers of a group stage are shared: the top teams of every group, plus the best of the next rank.
 */
final readonly class CompetitionQuotaSplit
{
    public function __construct(
        public int $perGroup,
        public int $bestRanked,
        public int $groupCount,
        public int $qualifiers,
    ) {}

    public static function forGroups(int $qualifiers, int $groupCount): self
    {
        $perGroup = $groupCount > 0 ? intdiv($qualifiers, $groupCount) : 0;

        return new self($perGroup, $qualifiers - $perGroup * $groupCount, $groupCount, $qualifiers);
    }

    public function describe(): string
    {
        $text = $this->perGroup === 1 ? 'juara tiap grup' : $this->perGroup . ' teratas tiap grup';

        if ($this->bestRanked > 0) {
            $text .= ' + ' . $this->bestRanked . ' peringkat ' . ($this->perGroup + 1) . ' terbaik';
        }

        return $text;
    }

    public function byeCount(): int
    {
        $slots = 1;

        while ($slots < $this->qualifiers) {
            $slots *= 2;
        }

        return $slots - $this->qualifiers;
    }
}
