<?php

use App\Contracts\BtnInboundPaymentAuthenticator;
use App\DTOs\VerifiedBtnPaymentNotification;
use App\Models\PlatformSetting;
use Illuminate\Http\Request;

beforeEach(function (): void {
    config([
        'btn.api_key' => 'partner-test-id',
        'btn.api_secret' => 'client-secret-test',
    ]);

    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => 'dedicated_tenant']);
});

it('authenticates a signed BTN payment callback and maps its configured merchant identity', function (): void {
    $payload = btnInboundPaymentPayload();
    $timestamp = now()->setTimezone('Asia/Bangkok')->format('Y-m-d\TH:i:sP');
    $request = signedBtnPaymentRequest($payload, 'partner-test-id', 'client-secret-test', $timestamp);

    $notification = app(BtnInboundPaymentAuthenticator::class)->authenticate($request);

    expect($notification)->toBeInstanceOf(VerifiedBtnPaymentNotification::class)
        ->and($notification->merchantOwnerType)->toBe('dedicated_merchant')
        ->and($notification->merchantOwnerKey)->toBe('BINNA_BANUA')
        ->and($notification->paymentRequestId)->toBe('05221501099104')
        ->and($notification->paidAmount)->toBe('60000.00')
        ->and($notification->paidCurrency)->toBe('IDR');
});

it('rejects a callback when its partner id does not match the configured BTN API key', function (): void {
    $request = signedBtnPaymentRequest(
        btnInboundPaymentPayload(),
        'another-partner-id',
        'client-secret-test',
        now()->setTimezone('Asia/Bangkok')->format('Y-m-d\TH:i:sP'),
    );

    expect(fn () => app(BtnInboundPaymentAuthenticator::class)->authenticate($request))
        ->toThrow(RuntimeException::class);
});

it('rejects a callback with an invalid signature', function (): void {
    $request = signedBtnPaymentRequest(
        btnInboundPaymentPayload(),
        'partner-test-id',
        'wrong-secret',
        now()->setTimezone('Asia/Bangkok')->format('Y-m-d\TH:i:sP'),
    );

    expect(fn () => app(BtnInboundPaymentAuthenticator::class)->authenticate($request))
        ->toThrow(RuntimeException::class);
});

it('rejects a callback body changed after its signature was generated', function (): void {
    $payload = btnInboundPaymentPayload();
    $request = signedBtnPaymentRequest(
        $payload,
        'partner-test-id',
        'client-secret-test',
        now()->setTimezone('Asia/Bangkok')->format('Y-m-d\TH:i:sP'),
    );
    $changedPayload = [...$payload, 'paidAmount' => ['value' => '60001.00', 'currency' => 'IDR']];
    $changedBody = json_encode($changedPayload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    $changedRequest = Request::create(
        '/snap/v1/transfer-va/payment',
        'POST',
        server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PARTNER_ID' => $request->header('X-PARTNER-ID'),
            'HTTP_X_TIMESTAMP' => $request->header('X-TIMESTAMP'),
            'HTTP_X_SIGNATURE' => $request->header('X-SIGNATURE'),
        ],
        content: $changedBody,
    );

    expect(fn () => app(BtnInboundPaymentAuthenticator::class)->authenticate($changedRequest))
        ->toThrow(RuntimeException::class);
});

it('rejects callback timestamps outside the BTN two-minute window', function (): void {
    $request = signedBtnPaymentRequest(
        btnInboundPaymentPayload(),
        'partner-test-id',
        'client-secret-test',
        now()->subMinutes(3)->setTimezone('Asia/Bangkok')->format('Y-m-d\TH:i:sP'),
    );

    expect(fn () => app(BtnInboundPaymentAuthenticator::class)->authenticate($request))
        ->toThrow(RuntimeException::class);
});

it('rejects a callback when required BTN API credentials are missing', function (): void {
    config(['btn.api_secret' => null]);
    $request = signedBtnPaymentRequest(
        btnInboundPaymentPayload(),
        'partner-test-id',
        'client-secret-test',
        now()->setTimezone('Asia/Bangkok')->format('Y-m-d\TH:i:sP'),
    );

    expect(fn () => app(BtnInboundPaymentAuthenticator::class)->authenticate($request))
        ->toThrow(RuntimeException::class);
});

/** @return array<string, mixed> */
function btnInboundPaymentPayload(): array
{
    return [
        'partnerServiceId' => '   9000',
        'customerNo' => '085933245068',
        'virtualAccountNo' => '   9000085933245068',
        'trxId' => '2023052200100000026',
        'paymentRequestId' => '05221501099104',
        'paidAmount' => ['value' => '60000.00', 'currency' => 'IDR'],
        'totalAmount' => ['value' => '60000.00', 'currency' => 'IDR'],
        'trxDateTime' => '2022-11-21T11:22:18Z',
        'referenceNo' => '2023052200100000026',
        'journalNum' => '6200423',
        'sourceBankCode' => '200',
        'additionalInfo' => new stdClass,
    ];
}

/**
 * @param  array<string, mixed>  $payload
 */
function signedBtnPaymentRequest(array $payload, string $partnerId, string $secret, string $timestamp): Request
{
    $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    $bodyHash = hash('sha256', $body);
    $stringToSign = 'POST:/snap/v1/transfer-va/payment:' . $bodyHash . ':' . $timestamp;
    $signature = base64_encode(hash_hmac('sha512', $stringToSign, $secret, true));

    return Request::create(
        '/snap/v1/transfer-va/payment',
        'POST',
        server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PARTNER_ID' => $partnerId,
            'HTTP_X_TIMESTAMP' => $timestamp,
            'HTTP_X_SIGNATURE' => $signature,
        ],
        content: $body,
    );
}
