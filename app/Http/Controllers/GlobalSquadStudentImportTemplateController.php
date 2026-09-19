<?php

namespace App\Http\Controllers;

use App\Exports\GlobalSquadStudentImportTemplateExport;
use App\Models\User;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class GlobalSquadStudentImportTemplateController extends Controller
{
    public function __invoke(): BinaryFileResponse
    {
        $user = auth()->user();
        abort_unless($user instanceof User
            && $user->tenant_id !== null
            && ($user->hasRole('admin') || $user->hasPermission('squad.student.assign')), 403);

        return Excel::download(new GlobalSquadStudentImportTemplateExport, 'template-import-siswa-tim-global.xlsx');
    }
}
