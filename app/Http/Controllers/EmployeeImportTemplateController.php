<?php

namespace App\Http\Controllers;

use App\Exports\EmployeeImportTemplateExport;
use App\Filament\App\Resources\Employees\EmployeeResource;
use App\Models\User;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class EmployeeImportTemplateController extends Controller
{
    public function __invoke(): BinaryFileResponse
    {
        $user = auth()->user();

        abort_unless($user instanceof User && EmployeeResource::canCreate(), 403);

        return Excel::download(new EmployeeImportTemplateExport, 'template-import-employee.xlsx');
    }
}
