<?php

namespace App\Http\Controllers;

use App\Models\FinanceBill;
use App\Models\User;
use App\Services\FinanceBillReceiptPdfService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class FinanceBillReceiptController extends Controller
{
    public function __construct(
        private readonly FinanceBillReceiptPdfService $pdfService,
    ) {}

    public function pdf(Request $request, string $bill): Response
    {
        $user = $request->user();

        abort_unless(
            $user instanceof User
            && filled($user->tenant_id)
            && ($user->hasRole('admin') || $user->hasPermission('finance_bill.view')),
            403,
        );

        $financeBill = FinanceBill::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereKey($bill)
            ->firstOrFail();

        abort_unless($financeBill->status === 'paid', 404);

        return $this->pdfService->download($financeBill, $user, inline: true);
    }
}
