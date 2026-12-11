<?php

namespace App\Http\Controllers;

use App\Exports\WalletReconciliationExport;
use App\Models\PlatformUser;
use App\Services\WalletReconciliationService;
use App\Support\TenantTimezone;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class WalletReconciliationExportController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse
    {
        $user = auth('platform')->user();

        abort_unless($user instanceof PlatformUser && $user->is_active, 403);

        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'tenant_id' => ['nullable', 'uuid'],
        ]);

        $bounds = TenantTimezone::utcBounds($filters['from'] ?? null, $filters['until'] ?? null, TenantTimezone::DEFAULT);

        $report = app(WalletReconciliationService::class)->report(
            $bounds['from'],
            $bounds['until'],
            $filters['tenant_id'] ?? null,
        );

        return Excel::download(new WalletReconciliationExport($report['rows']), 'rekonsiliasi-dompet-ssb.xlsx');
    }
}
