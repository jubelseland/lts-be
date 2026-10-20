<?php

namespace App\Contracts;

interface BtnInboundInquiryProcessor
{
    /**
     * @param  array<string, mixed>  $verifiedInquiry
     * @return array<string, mixed>
     */
    public function process(array $verifiedInquiry): array;
}
