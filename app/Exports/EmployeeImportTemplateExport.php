<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

final class EmployeeImportTemplateExport implements Export, WithMultipleSheets
{
    /** @return array<int, Export> */
    public function sheets(): array
    {
        return [
            new EmployeeImportTemplateSheet,
            new EmployeeImportExampleSheet,
            new EmployeeImportGuideExport,
        ];
    }
}
