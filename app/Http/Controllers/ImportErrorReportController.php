<?php

namespace App\Http\Controllers;

use App\Exports\ImportErrorReportExport;
use App\Imports\ImportErrorReport;
use App\Models\User;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ImportErrorReportController extends Controller
{
    public function __invoke(ImportErrorReport $reports, string $token): BinaryFileResponse
    {
        $user = auth()->user();

        abort_unless($user instanceof User, 403);

        $report = $reports->retrieve($user, $token);

        abort_if($report === null, 404, 'Laporan sudah kedaluwarsa. Unggah ulang file untuk membuat laporan baru.');

        return Excel::download(
            new ImportErrorReportExport($report['kind'], $report['rows']),
            'baris-import-bermasalah-' . $report['kind']->value . '.xlsx',
        );
    }
}
