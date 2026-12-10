<?php

namespace App\Services;

use App\DTOs\BtnSnapPreparedRequest;
use App\DTOs\BtnSnapTransactionResponse;
use App\Exceptions\BtnSnapException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class BtnSnapTransactionClient
{
    /** @var array<string, string> */
    private const SUCCESS_CODES = [
        '/snap/v1/transfer-va/create-va' => '2002700',
        '/snap/v1/transfer-va/inquiry-va' => '2003000',
        '/snap/v1/transfer-va/update-va' => '2002800',
        '/snap/v1/transfer-va/delete-va' => '2003100',
        '/snap/v1/transfer-va/status' => '2002600',
    ];

    /** @var array<string, string> */
    private const TOKEN_ERROR_CODES = [
        '/snap/v1/transfer-va/create-va' => '4012701',
        '/snap/v1/transfer-va/inquiry-va' => '4013001',
        '/snap/v1/transfer-va/update-va' => '4012801',
        '/snap/v1/transfer-va/delete-va' => '4013101',
        '/snap/v1/transfer-va/status' => '4012601',
    ];

    public function __construct(
        private readonly BtnSnapTokenClient $tokenClient,
        private readonly BtnSnapTransactionRequestFactory $requestFactory,
    ) {}

    /** @param array<string, mixed> $payload */
    public function send(string $path, array $payload, ?string $externalId = null): BtnSnapTransactionResponse
    {
        return $this->sendWithTokenRetry($path, $payload, $externalId, true);
    }

    /** @param array<string, mixed> $payload */
    public function sendOnce(string $path, array $payload, ?string $externalId = null): BtnSnapTransactionResponse
    {
        return $this->sendWithTokenRetry($path, $payload, $externalId, false);
    }

    /** @param array<string, mixed> $payload */
    private function sendWithTokenRetry(
        string $path,
        array $payload,
        ?string $externalId,
        bool $retryOnTokenError,
    ): BtnSnapTransactionResponse {
        if (! isset(self::SUCCESS_CODES[$path])) {
            throw new BtnSnapException('BTN transaction endpoint is not supported.');
        }

        $token = $this->tokenClient->getAccessToken();
        $firstResponse = $this->sendPrepared($this->requestFactory->prepare(
            $path,
            $payload,
            $this->accessToken($token->authorizationHeader()),
            $externalId,
        ));

        if (! $retryOnTokenError || $firstResponse->responseCode !== self::TOKEN_ERROR_CODES[$path]) {
            return $firstResponse;
        }

        Log::warning('BTN SNAP transaction token was rejected; requesting one refreshed token and retrying.', [
            'path' => $path,
            'response_code' => $firstResponse->responseCode,
            'external_id' => $firstResponse->externalIds[0] ?? null,
        ]);

        $refreshedToken = $this->tokenClient->getAccessToken(forceRefresh: true);
        $retryResponse = $this->sendPrepared($this->requestFactory->prepare(
            $path,
            $payload,
            $this->accessToken($refreshedToken->authorizationHeader()),
        ));

        return new BtnSnapTransactionResponse(
            $retryResponse->httpStatus,
            $retryResponse->responseCode,
            $retryResponse->responseMessage,
            $retryResponse->payload,
            $retryResponse->transportUnknown,
            array_values(array_unique([...$firstResponse->externalIds, ...$retryResponse->externalIds])),
        );
    }

    private function sendPrepared(BtnSnapPreparedRequest $request): BtnSnapTransactionResponse
    {
        $baseUrl = config('btn.base_url');
        if (! is_string($baseUrl) || trim($baseUrl) === '') {
            throw new BtnSnapException('BTN HTTP configuration is incomplete.');
        }

        $parts = parse_url($baseUrl);
        $basePath = is_array($parts) ? rtrim((string) ($parts['path'] ?? ''), '/') : '';
        if (! in_array($basePath, ['', '/snap/v1'], true)) {
            throw new BtnSnapException('BTN base URL path is not supported.');
        }

        $url = rtrim($baseUrl, '/') . ($basePath === '/snap/v1' ? substr($request->path, strlen('/snap/v1')) : $request->path);

        $externalId = $request->headers()['X-EXTERNAL-ID'] ?? null;
        Log::info('BTN SNAP transaction request sending.', [
            'path' => $request->path,
            'external_id' => $externalId,
            ...$this->requestDiagnostics($request),
        ]);

        try {
            $response = Http::withOptions(['allow_redirects' => false])
                ->timeout((int) config('btn.timeout', 15))
                ->connectTimeout((int) config('btn.connect_timeout', 5))
                ->withHeaders($request->headers())
                ->withBody($request->body, 'application/json')
                ->post($url);
        } catch (ConnectionException $exception) {
            Log::warning('BTN SNAP transaction transport outcome is unknown.', [
                'path' => $request->path,
                'external_id' => $externalId,
                'exception_type' => $exception::class,
                'request_body_sha256' => hash('sha256', $request->body),
            ]);

            return new BtnSnapTransactionResponse(null, null, null, null, true, [$request->headers()['X-EXTERNAL-ID']]);
        }

        $payload = $response->json();
        $payload = is_array($payload) ? $payload : null;
        $responseCode = is_array($payload) && isset($payload['responseCode']) && is_scalar($payload['responseCode'])
            ? (string) $payload['responseCode']
            : null;
        if ($responseCode !== null && preg_match('/^\d{7}$/', $responseCode) !== 1) {
            $responseCode = null;
        }

        $responseMessage = is_array($payload) ? $this->sanitizeMessage($payload['responseMessage'] ?? null) : null;
        Log::info('BTN SNAP transaction response received.', [
            'path' => $request->path,
            'external_id' => $externalId,
            'http_status' => $response->status(),
            'response_code' => $responseCode,
            'response_message' => $responseMessage,
            'request_body_sha256' => hash('sha256', $request->body),
        ]);

        return new BtnSnapTransactionResponse(
            $response->status(),
            $responseCode,
            $responseMessage,
            $payload,
            false,
            [$request->headers()['X-EXTERNAL-ID']],
        );
    }

    private function accessToken(string $authorizationHeader): string
    {
        if (! str_starts_with($authorizationHeader, 'Bearer ')) {
            throw new BtnSnapException('BTN token response is invalid.');
        }

        return substr($authorizationHeader, strlen('Bearer '));
    }

    private function sanitizeMessage(mixed $message): ?string
    {
        if (! is_string($message)) {
            return null;
        }

        $message = preg_replace('/[^\pL\pN .,_:\/-]/u', '', $message) ?? '';

        return mb_substr(trim($message), 0, 120) ?: null;
    }

    /**
     * @return array<string, mixed>
     */
    private function requestDiagnostics(BtnSnapPreparedRequest $request): array
    {
        $payload = json_decode($request->body, true);
        if (! is_array($payload)) {
            return [
                'request_body_bytes' => strlen($request->body),
                'request_body_sha256' => hash('sha256', $request->body),
                'request_json_valid' => false,
            ];
        }

        $additionalInfo = is_array($payload['additionalInfo'] ?? null) ? $payload['additionalInfo'] : [];
        $partnerServiceId = $payload['partnerServiceId'] ?? null;
        $customerNo = $payload['customerNo'] ?? null;
        $virtualAccountNo = $payload['virtualAccountNo'] ?? null;
        $trxId = $payload['trxId'] ?? null;
        $totalAmount = is_array($payload['totalAmount'] ?? null) ? $payload['totalAmount'] : [];
        $currentAccountNo = $additionalInfo['currentAccountNo'] ?? null;

        return [
            'request_body_bytes' => strlen($request->body),
            'request_body_sha256' => hash('sha256', $request->body),
            'request_json_valid' => true,
            'request_fields' => array_keys($payload),
            'partner_service_id_json' => is_string($partnerServiceId) ? json_encode($partnerServiceId, JSON_UNESCAPED_UNICODE) : null,
            'partner_service_id_length' => is_string($partnerServiceId) ? strlen($partnerServiceId) : null,
            'customer_no_masked' => $this->maskIdentifier($customerNo),
            'customer_no_length' => is_string($customerNo) ? strlen($customerNo) : null,
            'virtual_account_no_masked' => $this->maskIdentifier($virtualAccountNo),
            'virtual_account_no_length' => is_string($virtualAccountNo) ? strlen($virtualAccountNo) : null,
            'trx_id' => is_string($trxId) ? $trxId : null,
            'trx_id_length' => is_string($trxId) ? strlen($trxId) : null,
            'virtual_account_name_length' => is_string($payload['virtualAccountName'] ?? null)
                ? mb_strlen($payload['virtualAccountName'], 'UTF-8')
                : null,
            'total_amount' => $totalAmount['value'] ?? null,
            'currency' => $totalAmount['currency'] ?? null,
            'virtual_account_trx_type' => $payload['virtualAccountTrxType'] ?? null,
            'expired_date_length' => is_string($payload['expiredDate'] ?? null)
                ? strlen($payload['expiredDate'])
                : null,
            'additional_info_fields' => array_keys($additionalInfo),
            'description' => $additionalInfo['description'] ?? null,
            'payment_label' => $additionalInfo['payment'] ?? null,
            'payment_code_length' => is_string($additionalInfo['paymentCode'] ?? null)
                ? strlen($additionalInfo['paymentCode'])
                : null,
            'current_account_no_masked' => $this->maskIdentifier($currentAccountNo),
            'authorization_header_logged' => false,
            'signature_header_logged' => false,
        ];
    }

    private function maskIdentifier(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        $visibleSuffix = substr($value, -4);

        return str_repeat('*', max(strlen($value) - strlen($visibleSuffix), 0)) . $visibleSuffix;
    }
}
