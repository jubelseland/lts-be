<?php

namespace App\Http\Controllers;

use App\Contracts\BtnInboundInquiryAuthenticator;
use App\Services\BtnInboundInquiryProcessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Throwable;

final class BtnInboundInquiryController extends Controller
{
    public function __construct(
        private readonly BtnInboundInquiryAuthenticator $authenticator,
        private readonly BtnInboundInquiryProcessor $processor,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        try {
            $merchant = $this->authenticator->authenticate($request);
        } catch (Throwable) {
            return response()->json(['responseCode' => '4012401', 'responseMessage' => 'Access Token Invalid'], 401);
        }

        if (! $request->isJson()) {
            return response()->json(['responseCode' => '4002400', 'responseMessage' => 'Parsing Error'], 400);
        }

        $validator = Validator::make($request->json()->all(), [
            'partnerServiceId' => ['required', 'string', 'max:64'],
            'customerNo' => ['required', 'string', 'max:64'],
            'virtualAccountNo' => ['required', 'string', 'max:64'],
            'trxDateInit' => ['sometimes', 'nullable', 'string', 'max:128'],
            'channelCode' => ['sometimes', 'nullable', 'numeric', 'max:99999999'],
            'language' => ['sometimes', 'nullable', 'string', 'max:16'],
            'sourceBankCode' => ['sometimes', 'nullable', 'string', 'max:16'],
            'inquiryRequestId' => ['required', 'string', 'max:64'],
            'additionalInfo' => ['sometimes', 'nullable', 'array'],
            'additionalIfo' => ['sometimes', 'nullable'],
        ]);

        if ($validator->fails()) {
            return response()->json(['responseCode' => '4002401', 'responseMessage' => 'Invalid Field Format'], 400);
        }

        try {
            $response = $this->processor->process($merchant, $validator->validated());
        } catch (Throwable) {
            return response()->json(['responseCode' => '5002400', 'responseMessage' => 'Processing Failed'], 500);
        }

        if ($response === null) {
            return response()->json(['responseCode' => '4042411', 'responseMessage' => 'Invalid Virtual Account'], 404);
        }

        return response()->json($response);
    }
}
