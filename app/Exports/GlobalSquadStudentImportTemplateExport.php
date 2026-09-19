<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

final class GlobalSquadStudentImportTemplateExport implements Export, WithMultipleSheets
{
    /** @return array<int, object> */
    public function sheets(): array
    {
        return [
            new GlobalSquadStudentImportTemplateSheet,
            new GlobalSquadStudentImportExampleSheet,
            new GlobalSquadStudentImportGuideExport,
        ];
    }
}
