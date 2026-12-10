<?php

namespace App\Services;

use App\Contracts\BtnInboundInquiryAuthenticator;
use App\DTOs\VerifiedBtnInboundMerchant;
use Illuminate\Http\Request;
use RuntimeException;

final class UnavailableBtnInboundInquiryAuthenticator implements BtnInboundInquiryAuthenticator
{
    public function authenticate(Request $request): VerifiedBtnInboundMerchant
    {
        throw new RuntimeException('BTN inbound callback authentication is not configured; no inquiry is trusted.');
    }
}
