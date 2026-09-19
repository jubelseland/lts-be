<?php

namespace App\Http\Controllers;

use App\Exports\SquadStudentImportTemplateExport;
use App\Models\Squad;
use App\Models\User;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class SquadStudentImportTemplateController extends Controller
{
    public function __invoke(string $squad): BinaryFileResponse
    {
        $user = auth()->user();
        abort_unless($user instanceof User
            && $user->tenant_id !== null
            && ($user->hasRole('admin') || $user->hasPermission('squad.student.assign')), 403);

        $record = Squad::query()
            ->where('tenant_id', $user->tenant_id)
            ->with('ageClass')
            ->whereKey($squad)
            ->firstOrFail();

        return Excel::download(new SquadStudentImportTemplateExport($record), 'template-import-siswa-tim-' . $record->code . '.xlsx');
    }
}
