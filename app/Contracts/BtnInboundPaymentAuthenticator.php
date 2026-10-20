<?php

namespace App\Contracts;

use App\DTOs\VerifiedBtnPaymentNotification;
use Illuminate\Http\Request;

interface BtnInboundPaymentAuthenticator
{
    public function authenticate(Request $request): VerifiedBtnPaymentNotification;
}
