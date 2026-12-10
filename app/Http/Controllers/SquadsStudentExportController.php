<?php

namespace App\Http\Controllers;

use App\Exports\SquadsStudentExport;
use App\Filament\App\Resources\Squads\SquadResource;
use App\Models\User;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class SquadsStudentExportController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse
    {
        $user = auth()->user();
        abort_unless($user instanceof User
            && $user->tenant_id !== null
            && ($user->hasRole('admin') || $user->hasPermission('squad.view')), 403);

        $validated = $request->validate([
            'squads' => ['nullable', 'array'],
            'squads.*' => ['string'],
        ]);

        $requestedIds = collect($validated['squads'] ?? [])
            ->filter(fn (mixed $id): bool => is_string($id) && filled($id))
            ->values();

        $query = SquadResource::getEloquentQuery()
            ->select(['id', 'tenant_id', 'age_class_id', 'name'])
            ->with('ageClass:id,name,age');

        if ($requestedIds->isNotEmpty()) {
            $query->whereIn('id', $requestedIds->all());
        }

        $squads = $query->get();
        abort_if($squads->isEmpty(), 422, 'Tidak ada Tim yang dapat diekspor.');

        return Excel::download(
            new SquadsStudentExport($user, $squads),
            $requestedIds->isEmpty() ? 'siswa-semua-tim.xlsx' : 'siswa-tim-terpilih.xlsx',
        );
    }
}
