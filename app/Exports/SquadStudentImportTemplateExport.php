<?php

namespace App\Exports;

use App\Models\Squad;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

final class SquadStudentImportTemplateExport implements Export, WithMultipleSheets
{
    public function __construct(private readonly Squad $squad) {}

    /** @return array<int, object> */
    public function sheets(): array
    {
        return [
            new SquadStudentImportTemplateSheet,
            new SquadStudentImportExampleSheet,
            new SquadStudentImportGuideExport($this->squad),
        ];
    }
}
