<?php

namespace App\Http\Controllers;

use App\Exports\SquadStudentExport;
use App\Filament\App\Resources\Squads\SquadResource;
use App\Models\User;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class SquadStudentExportController extends Controller
{
    public function __invoke(string $squad): BinaryFileResponse
    {
        $user = auth()->user();
        abort_unless($user instanceof User
            && $user->tenant_id !== null
            && ($user->hasRole('admin') || $user->hasPermission('squad.view')), 403);

        $record = SquadResource::getEloquentQuery()
            ->select(['id', 'tenant_id', 'age_class_id', 'code', 'name'])
            ->with('ageClass:id,name,age')
            ->whereKey($squad)
            ->firstOrFail();

        return Excel::download(new SquadStudentExport($user, $record), 'siswa-tim-' . $record->code . '.xlsx');
    }
}
