<?php

namespace App\Http\Controllers;

use App\Models\FinanceBill;
use App\Models\User;
use App\Services\FinanceBillReceiptService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class FinanceBillReceiptController extends Controller
{
    public function __construct(private readonly FinanceBillReceiptService $receiptService) {}

    public function __invoke(Request $request, string $bill): View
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

        return view('finance.bills.receipt', $this->receiptService->viewData($financeBill, $user));
    }
}
