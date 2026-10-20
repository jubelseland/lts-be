<?php

namespace App\Http\Controllers;

use App\Contracts\BtnInboundPaymentAuthenticator;
use App\DTOs\VerifiedBtnPaymentNotification;
use App\Enums\BtnPaymentEventProcessingStatus;
use App\Models\BtnPaymentEvent;
use App\Models\BtnVirtualAccount;
use App\Services\BtnInboundPaymentRequestParser;
use App\Services\BtnPaymentEventProcessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use stdClass;
use Throwable;

final class BtnInboundPaymentController extends Controller
{
    public function __construct(
        private readonly BtnInboundPaymentAuthenticator $authenticator,
        private readonly BtnPaymentEventProcessor $processor,
        private readonly BtnInboundPaymentRequestParser $parser,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        Log::info('BTN inbound payment callback received.', [
            'method' => $request->method(),
            'path' => $request->path(),
            'body_bytes' => strlen($request->getContent()),
            'partner_id_header_present' => is_string($request->header('X-PARTNER-ID')),
            'timestamp_header_present' => is_string($request->header('X-TIMESTAMP')),
            'signature_header_present' => is_string($request->header('X-SIGNATURE')),
        ]);

        try {
            $notification = $this->authenticator->authenticate($request);
        } catch (Throwable) {
            Log::warning('BTN inbound payment callback rejected.', [
                'stage' => 'authentication',
                'response_code' => '4012501',
            ]);

            return response()->json(['responseCode' => '4012501', 'responseMessage' => 'Access Token Invalid'], 401);
        }

        if (! $this->parser->accepts($request, $notification)) {
            Log::warning('BTN inbound payment callback rejected.', [
                'stage' => 'payload_validation',
                'response_code' => '4002501',
            ]);

            return response()->json(['responseCode' => '4002501', 'responseMessage' => 'Invalid Field Format'], 400);
        }

        try {
            $event = $this->processor->process($notification);
        } catch (Throwable $exception) {
            Log::error('BTN inbound payment callback processing failed.', [
                'stage' => 'processing',
                'exception' => $exception::class,
                'response_code' => '5002500',
            ]);

            return response()->json(['responseCode' => '5002500', 'responseMessage' => 'Processing Failed'], 500);
        }

        if ($event->processing_status !== BtnPaymentEventProcessingStatus::Processed->value) {
            Log::warning('BTN inbound payment callback requires reconciliation.', [
                'event_id' => $event->getKey(),
                'processing_status' => $event->processing_status,
                'error_code' => $event->error_code,
                'response_code' => '5002500',
            ]);

            return response()->json(['responseCode' => '5002500', 'responseMessage' => 'Processing Failed'], 500);
        }

        $account = $event->virtualAccount;
        if (! $account instanceof BtnVirtualAccount) {
            Log::error('BTN inbound payment callback has no linked virtual account.', [
                'event_id' => $event->getKey(),
                'response_code' => '5002500',
            ]);

            return response()->json(['responseCode' => '5002500', 'responseMessage' => 'Processing Failed'], 500);
        }

        Log::info('BTN inbound payment callback accepted.', [
            'event_id' => $event->getKey(),
            'response_code' => '2002500',
        ]);

        return response()->json($this->successResponse($event, $notification, $account));
    }

    /** @return array<string, mixed> */
    private function successResponse(BtnPaymentEvent $event, VerifiedBtnPaymentNotification $notification, BtnVirtualAccount $account): array
    {
        $bill = $event->financeBill;

        return [
            'responseCode' => '2002500',
            'responseMessage' => 'Successful',
            'virtualAccountData' => [
                'paymentFlagStatus' => '00',
                'paymentFlagReason' => ['english' => 'Success', 'indonesia' => 'Sukses'],
                'partnerServiceId' => $notification->normalizedPartnerServiceId(),
                'customerNo' => $notification->normalizedCustomerNo(),
                'virtualAccountNo' => $account->wire_virtual_account_no,
                'virtualAccountName' => $account->virtual_account_name,
                'trxId' => $notification->trxId,
                'paymentRequestId' => $notification->paymentRequestId,
                'paidAmount' => ['value' => $notification->paidAmount, 'currency' => $notification->paidCurrency],
                'totalAmount' => [
                    'value' => $notification->totalAmount ?? (string) $account->total_amount,
                    'currency' => $notification->totalCurrency ?? $account->currency,
                ],
                'trxDateTime' => $notification->trxDateTime,
                'referenceNo' => $notification->referenceNo,
                'journalNum' => $notification->journalNum,
                'flagAdvise' => $notification->flagAdvise ?? 'N',
                'billDetails' => $bill === null ? [] : [[
                    'billName' => mb_substr((string) ($bill->title_id ?? $bill->invoice_number ?? ''), 0, 20),
                ]],
                'freeTexts' => [],
            ],
            'additionalInfo' => new stdClass,
        ];
    }
}
