<?php

namespace App\Http\Controllers;

use App\Models\SubscriptionInvoice;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class SubscriptionInvoicePdfController extends Controller
{
    public function __invoke(SubscriptionInvoice $invoice): Response
    {
        $user = auth('web')->user();

        abort_unless($user instanceof User
            && $user->is_active
            && $user->tenant_id === $invoice->tenant_id
            && $user->hasRole('admin'), 403);

        return Pdf::loadView('finance.subscriptions.invoice-pdf', ['invoice' => $invoice->loadMissing('tenant')])
            ->setPaper('a4')
            ->setOptions(['defaultFont' => 'DejaVu Sans', 'isJavascriptEnabled' => false, 'isRemoteEnabled' => false])
            ->download($invoice->number . '.pdf');
    }
}
