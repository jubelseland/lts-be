<?php

namespace App\Contracts;

use App\DTOs\VerifiedBtnInboundMerchant;
use Illuminate\Http\Request;

interface BtnInboundInquiryAuthenticator
{
    public function authenticate(Request $request): VerifiedBtnInboundMerchant;
}
