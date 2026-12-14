<?php

namespace App\Http\Controllers;

use App\Models\SubscriptionInvoice;
use App\Models\User;
use Illuminate\Contracts\View\View;

/** One invoice as a printable page, for the admin of the SSB it bills. */
class SubscriptionInvoiceController extends Controller
{
    public function __invoke(SubscriptionInvoice $invoice): View
    {
        $user = auth('web')->user();

        abort_unless($user instanceof User
            && $user->is_active
            && $user->tenant_id === $invoice->tenant_id
            && $user->hasRole('admin'), 403);

        return view('finance.subscriptions.invoice', ['invoice' => $invoice->loadMissing('tenant')]);
    }
}
