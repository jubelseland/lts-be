<?php

namespace App\Services;

use App\DTOs\VerifiedBtnPaymentNotification;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class BtnInboundPaymentRequestParser
{
    public function accepts(Request $request, VerifiedBtnPaymentNotification $notification): bool
    {
        if (! $request->isJson()) {
            return false;
        }

        $payload = $request->json()->all();
        $validator = Validator::make($payload, [
            'partnerServiceId' => ['required', 'string', 'max:8'],
            'customerNo' => ['required', 'string', 'max:15'],
            'virtualAccountNo' => ['required', 'string', 'max:24'],
            'trxId' => ['required', 'string', 'max:19'],
            'paymentRequestId' => ['required', 'string', 'max:64'],
            'channelCode' => [
                'sometimes',
                'nullable',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ((! is_string($value) && ! is_int($value)) || preg_match('/^\d{1,4}$/', (string) $value) !== 1) {
                        $fail("The {$attribute} field must contain up to 4 digits.");
                    }
                },
            ],
            'hashedSourceAccountNo' => ['sometimes', 'nullable', 'string', 'max:19'],
            'sourceBankCode' => ['sometimes', 'nullable', 'string', 'max:3'],
            'paidAmount' => ['required', 'array'],
            'paidAmount.value' => ['required', 'string', 'max:15'],
            'paidAmount.currency' => ['required', 'string', 'max:4'],
            'totalAmount' => ['sometimes', 'nullable', 'array'],
            'totalAmount.value' => ['required_with:totalAmount', 'string', 'max:15'],
            'totalAmount.currency' => ['required_with:totalAmount', 'string', 'max:4'],
            'trxDateTime' => ['sometimes', 'nullable', 'string', 'max:128'],
            'referenceNo' => ['sometimes', 'nullable', 'string', 'max:128'],
            'journalNum' => ['sometimes', 'nullable', 'string', 'max:128'],
            'flagAdvise' => ['sometimes', 'nullable', 'string', 'max:1'],
            'billDetails' => ['sometimes', 'nullable', 'array'],
            'billDetails.*' => ['array'],
            'billDetails.*.billName' => ['required', 'string', 'max:20'],
            'freeTexts' => ['sometimes', 'nullable', 'array'],
            'freeTexts.*' => ['array'],
            'additionalInfo' => ['sometimes', 'nullable', 'array'],
        ]);

        if ($validator->fails()) {
            return false;
        }

        return trim((string) $payload['partnerServiceId']) === trim($notification->partnerServiceId)
            && trim((string) $payload['customerNo']) === $notification->normalizedCustomerNo()
            && trim((string) $payload['virtualAccountNo']) === $notification->normalizedVirtualAccountNo()
            && (string) $payload['paymentRequestId'] === $notification->paymentRequestId
            && ($payload['trxId'] ?? null) === $notification->trxId
            && ($payload['paidAmount']['value'] ?? null) === $notification->paidAmount
            && ($payload['paidAmount']['currency'] ?? null) === $notification->paidCurrency
            && ($payload['totalAmount']['value'] ?? null) === $notification->totalAmount
            && ($payload['totalAmount']['currency'] ?? null) === $notification->totalCurrency
            && ($payload['trxDateTime'] ?? null) === $notification->trxDateTime
            && ($payload['referenceNo'] ?? null) === $notification->referenceNo
            && ($payload['journalNum'] ?? null) === $notification->journalNum
            && (isset($payload['sourceBankCode']) ? (string) $payload['sourceBankCode'] : null) === $notification->sourceBankCode;
    }
}
