<?php

namespace App\Http\Controllers;

use App\Exports\StudentImportTemplateExport;
use App\Filament\App\Resources\Students\StudentResource;
use App\Models\User;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class StudentImportTemplateController extends Controller
{
    public function __invoke(): BinaryFileResponse
    {
        $user = auth()->user();

        abort_unless($user instanceof User && StudentResource::canCreate(), 403);

        return Excel::download(
            new StudentImportTemplateExport,
            'template-import-siswa.xlsx',
        );
    }
}
