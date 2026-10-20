<?php

namespace App\Services;

use App\Contracts\BtnInboundPaymentAuthenticator;
use App\DTOs\VerifiedBtnPaymentNotification;
use Illuminate\Http\Request;
use RuntimeException;

final class UnavailableBtnInboundPaymentAuthenticator implements BtnInboundPaymentAuthenticator
{
    public function authenticate(Request $request): VerifiedBtnPaymentNotification
    {
        throw new RuntimeException('BTN inbound callback authentication is not configured; no notification is trusted.');
    }
}
