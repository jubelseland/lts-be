<?php

namespace App\Exports;

use App\Models\Squad;
use App\Models\User;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

final class SquadsStudentExport implements Export, WithMultipleSheets
{
    /** @param Collection<int, Squad> $squads */
    public function __construct(
        private readonly User $actor,
        private readonly Collection $squads,
    ) {}

    public function sheets(): array
    {
        $usedTitles = [];

        return $this->squads
            ->map(function (Squad $squad) use (&$usedTitles): SquadStudentExport {
                $baseTitle = SquadStudentExport::titleForSquad($squad);
                $title = $baseTitle;
                $suffix = 2;

                while (isset($usedTitles[mb_strtolower($title)])) {
                    $suffixLabel = " ({$suffix})";
                    $title = mb_substr($baseTitle, 0, 31 - mb_strlen($suffixLabel)) . $suffixLabel;
                    $suffix++;
                }

                $usedTitles[mb_strtolower($title)] = true;

                return new SquadStudentExport($this->actor, $squad, $title);
            })
            ->all();
    }
}
