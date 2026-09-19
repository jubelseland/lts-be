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
        return $this->squads
            ->map(fn (Squad $squad): SquadStudentExport => new SquadStudentExport($this->actor, $squad))
            ->all();
    }
}
