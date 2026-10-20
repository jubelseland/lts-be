<?php

use App\Exceptions\BtnSnapException;
use App\Services\BtnCredentialFingerprint;
use App\Services\BtnSnapExternalIdGenerator;
use App\Services\BtnSnapTokenClient;
use App\Services\BtnSnapTokenSigner;
use App\Services\BtnSnapTransactionRequestFactory;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

function makeBtnSigningKeyPair(): array
{
    $options = [
        'private_key_bits' => 2048,
        'private_key_type' => OPENSSL_KEYTYPE_RSA,
    ];
    $herdOpenSslConfig = 'C:\\Program Files\\Herd\\resources\\app.asar.unpacked\\resources\\bin\\openssl.cnf';
    $exportOptions = [];
    if (is_file($herdOpenSslConfig)) {
        $options['config'] = $herdOpenSslConfig;
        $exportOptions['config'] = $herdOpenSslConfig;
    }

    $key = openssl_pkey_new($options);
    if (! $key instanceof OpenSSLAsymmetricKey || ! openssl_pkey_export($key, $privateKey, null, $exportOptions)) {
        throw new RuntimeException('Unable to create a mock BTN signing key for tests: ' . (is_file($herdOpenSslConfig) ? 'configuration file exists; ' : 'configuration file is missing; ') . (openssl_error_string() ?: 'no OpenSSL diagnostic'));
    }
    $details = openssl_pkey_get_details($key);
    if (! is_array($details) || ! openssl_pkey_get_private($privateKey) instanceof OpenSSLAsymmetricKey) {
        throw new RuntimeException('Unable to load the mock BTN signing key for tests.');
    }
    $path = tempnam(sys_get_temp_dir(), 'btn-private-');
    file_put_contents($path, $privateKey);

    return [$path, $details['key']];
}

beforeEach(function (): void {
    config([
        'btn.base_url' => 'https://devapi.btn.co.id',
        'btn.oauth_id' => 'oauth-test-id',
        'btn.api_key' => 'partner-test-id',
        'btn.api_secret' => 'client-secret-test',
        'btn.private_key_path' => null,
        'btn.origin' => 'https://ssb.example.test',
        'btn.channel_id' => '00001',
        'btn.timeout' => 8,
        'btn.connect_timeout' => 3,
        'btn.token_cache_safety_margin' => 30,
    ]);
    Cache::flush();
});

afterEach(function (): void {
    if (isset($this->privateKeyPath) && is_file($this->privateKeyPath)) {
        unlink($this->privateKeyPath);
    }
});

it('creates an RSA SHA256withRSA token signature that BTN can verify', function (): void {
    [$this->privateKeyPath, $publicKey] = makeBtnSigningKeyPair();
    config(['btn.private_key_path' => $this->privateKeyPath]);
    $timestamp = '2026-10-16T12:34:56+07:00';

    $signature = app(BtnSnapTokenSigner::class)->sign('oauth-test-id', $timestamp);
    $verified = openssl_verify('oauth-test-id|' . $timestamp, base64_decode($signature), $publicKey, OPENSSL_ALGO_SHA256);

    expect($verified)->toBe(1);
});

it('builds a compact transaction body and signs the exact transmitted bytes', function (): void {
    $payload = [
        'partnerServiceId' => ' 12345',
        'customerNo' => '123456789012',
        'additionalInfo' => ['currentAccountNo' => ''],
    ];
    $prepared = app(BtnSnapTransactionRequestFactory::class)->prepare(
        '/snap/v1/transfer-va/create-va',
        $payload,
        'opaque-access-token',
    );
    $headers = $prepared->headers();
    $timestamp = $headers['X-TIMESTAMP'];
    $expectedBody = '{"partnerServiceId":" 12345","customerNo":"123456789012","additionalInfo":{"currentAccountNo":""}}';
    $stringToSign = 'POST:/snap/v1/transfer-va/create-va:opaque-access-token:' . hash('sha256', $expectedBody) . ':' . $timestamp;
    $expectedSignature = base64_encode(hash_hmac('sha512', $stringToSign, 'client-secret-test', true));

    expect($prepared->method)->toBe('POST')
        ->and($prepared->body)->toBe($expectedBody)
        ->and($headers)->toMatchArray([
            'Content-Type' => 'application/json',
            'X-PARTNER-ID' => 'partner-test-id',
            'CHANNEL-ID' => '00001',
            'Origin' => 'https://ssb.example.test',
            'Authorization' => 'Bearer opaque-access-token',
            'X-SIGNATURE' => $expectedSignature,
        ])
        ->and($headers['X-EXTERNAL-ID'])->toMatch('/^[A-Z0-9]{16}$/')
        ->and($timestamp)->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+07:00$/');
});

it('keeps paymentCode optional, omits null, and signs each exact serialized body', function (): void {
    $basePayload = [
        'partnerServiceId' => ' 12345',
        'customerNo' => '123456789012',
        'additionalInfo' => ['currentAccountNo' => ''],
    ];
    $payloads = [
        'absent' => $basePayload,
        'empty string' => [...$basePayload, 'additionalInfo' => ['paymentCode' => '', 'currentAccountNo' => '']],
        'valid string' => [...$basePayload, 'additionalInfo' => ['paymentCode' => 'MOCK123', 'currentAccountNo' => '']],
        'null' => [...$basePayload, 'additionalInfo' => ['paymentCode' => null, 'currentAccountNo' => '']],
    ];

    foreach ($payloads as $case => $payload) {
        $prepared = app(BtnSnapTransactionRequestFactory::class)->prepare(
            '/snap/v1/transfer-va/create-va',
            $payload,
            'opaque-access-token',
        );
        $headers = $prepared->headers();
        $stringToSign = 'POST:/snap/v1/transfer-va/create-va:opaque-access-token:'
            . hash('sha256', $prepared->body)
            . ':' . $headers['X-TIMESTAMP'];
        $expectedSignature = base64_encode(hash_hmac('sha512', $stringToSign, 'client-secret-test', true));
        $decodedBody = json_decode($prepared->body, true, flags: JSON_THROW_ON_ERROR);

        expect($headers['X-SIGNATURE'])->toBe($expectedSignature)
            ->and($decodedBody['additionalInfo']['currentAccountNo'])->toBe('');

        if ($case === 'valid string') {
            expect($decodedBody['additionalInfo']['paymentCode'])->toBe('MOCK123');
        } elseif ($case === 'empty string') {
            expect(array_key_exists('paymentCode', $decodedBody['additionalInfo']))->toBeTrue()
                ->and($decodedBody['additionalInfo']['paymentCode'])->toBe('');
        } else {
            expect(array_key_exists('paymentCode', $decodedBody['additionalInfo']))->toBeFalse()
                ->and($prepared->body)->not->toContain('paymentCode');
        }
    }
});

it('rejects a non-string or overlength optional paymentCode without inventing a fallback', function (): void {
    $payload = [
        'additionalInfo' => ['paymentCode' => '123456789012'],
    ];

    expect(fn () => app(BtnSnapTransactionRequestFactory::class)->prepare(
        '/snap/v1/transfer-va/create-va',
        $payload,
        'opaque-access-token',
    ))->toThrow(BtnSnapException::class, 'BTN paymentCode must be a string of no more than 11 characters.');

    $payload['additionalInfo']['paymentCode'] = 123;
    expect(fn () => app(BtnSnapTransactionRequestFactory::class)->prepare(
        '/snap/v1/transfer-va/create-va',
        $payload,
        'opaque-access-token',
    ))->toThrow(BtnSnapException::class, 'BTN paymentCode must be a string of no more than 11 characters.');
});

it('requests a token with signed headers and caches the encrypted token response', function (): void {
    [$this->privateKeyPath, $publicKey] = makeBtnSigningKeyPair();
    config(['btn.private_key_path' => $this->privateKeyPath]);
    Log::spy();
    Http::fake([
        'https://devapi.btn.co.id/snap/v1/access-token/b2b' => Http::response([
            'responseCode' => '2007300',
            'responseMessage' => 'Successful',
            'accessToken' => 'test-access-token-sensitive',
            'tokenType' => 'Bearer',
            'expiresIn' => '900',
            'additionalInfo' => new stdClass,
        ], 200),
    ]);

    $result = app(BtnSnapTokenClient::class)->getAccessToken();
    $cacheKey = 'btn:snap:access-token:' . app(BtnCredentialFingerprint::class)->current();
    $encryptedCacheValue = Cache::get($cacheKey);

    Http::assertSent(function (Request $request) use ($publicKey): bool {
        $timestamp = $request->header('X-TIMESTAMP')[0] ?? '';
        $signature = base64_decode($request->header('X-SIGNATURE')[0] ?? '', true);

        return $request->url() === 'https://devapi.btn.co.id/snap/v1/access-token/b2b'
            && $request->method() === 'POST'
            && $request->body() === '{"grantType":"client_credentials","additionalInfo":{}}'
            && ($request->header('X-CLIENT-KEY')[0] ?? null) === 'oauth-test-id'
            && ($request->header('Origin')[0] ?? null) === 'https://ssb.example.test'
            && ($request->header('Content-Type')[0] ?? null) === 'application/json'
            && openssl_verify('oauth-test-id|' . $timestamp, $signature, $publicKey, OPENSSL_ALGO_SHA256) === 1;
    });

    expect($result->safeSummary())->toBe([
        'http_status' => 200,
        'response_code' => '2007300',
        'response_message' => 'Successful',
        'token_type' => 'Bearer',
        'expires_in' => 900,
    ])->and($encryptedCacheValue)->toBeString()
        ->and($encryptedCacheValue)->not->toContain('test-access-token-sensitive')
        ->and(print_r($result, true))->not->toContain('test-access-token-sensitive');

    $decryptedCache = json_decode(Crypt::decryptString($encryptedCacheValue), true, flags: JSON_THROW_ON_ERROR);
    expect($decryptedCache['access_token'])->toBe('test-access-token-sensitive');

    app(BtnSnapTokenClient::class)->getAccessToken();
    Http::assertSentCount(1);
});

it('partitions the access token cache by the configured BTN credential fingerprint', function (): void {
    [$this->privateKeyPath] = makeBtnSigningKeyPair();
    config(['btn.private_key_path' => $this->privateKeyPath]);
    Http::fake([
        '*' => Http::response([
            'responseCode' => '2007300',
            'responseMessage' => 'Successful',
            'accessToken' => 'merchant-scoped-token',
            'tokenType' => 'Bearer',
            'expiresIn' => '900',
        ], 200),
    ]);

    $client = app(BtnSnapTokenClient::class);
    $client->getAccessToken();
    config(['btn.api_secret' => 'rotated-client-secret-test']);
    $client->getAccessToken();
    config(['btn.api_key' => 'second-merchant-test-id']);
    $client->getAccessToken();

    Http::assertSentCount(3);
});

it('returns a sanitized BTN response for an unauthorized signature', function (): void {
    [$this->privateKeyPath] = makeBtnSigningKeyPair();
    config(['btn.private_key_path' => $this->privateKeyPath]);
    Http::fake([
        '*' => Http::response([
            'responseCode' => '4017300',
            'responseMessage' => 'Unauthorized Signature',
        ], 401),
    ]);

    try {
        app(BtnSnapTokenClient::class)->getAccessToken();
        test()->fail('Expected BTN authentication to be rejected.');
    } catch (BtnSnapException $exception) {
        expect($exception->httpStatus)->toBe(401)
            ->and($exception->responseCode)->toBe('4017300')
            ->and($exception->responseMessage)->toBe('Unauthorized Signature')
            ->and($exception->getMessage())->not->toContain('client-secret-test');
    }
});

it('does not expose credentials or tokens in cache logs or debug output', function (): void {
    [$this->privateKeyPath] = makeBtnSigningKeyPair();
    config(['btn.private_key_path' => $this->privateKeyPath]);
    Log::spy();
    Http::fake([
        '*' => Http::response([
            'responseCode' => '2007300',
            'responseMessage' => 'Successful',
            'accessToken' => 'must-not-appear-in-output',
            'tokenType' => 'Bearer',
            'expiresIn' => '900',
        ], 200),
    ]);

    $result = app(BtnSnapTokenClient::class)->getAccessToken();
    $debugOutput = print_r($result, true);
    $cacheKey = 'btn:snap:access-token:' . app(BtnCredentialFingerprint::class)->current();

    expect($debugOutput)->not->toContain('must-not-appear-in-output')
        ->and(Cache::get($cacheKey))->not->toContain('must-not-appear-in-output');

    Log::shouldHaveReceived('info')
        ->once()
        ->with('BTN SNAP token response received.', [
            'http_status' => 200,
            'response_code' => '2007300',
        ]);
});

it('fails safely when BTN token transport times out or cannot connect', function (): void {
    [$this->privateKeyPath] = makeBtnSigningKeyPair();
    config(['btn.private_key_path' => $this->privateKeyPath]);
    Http::fake(fn () => throw new ConnectionException('client-secret-test must not escape'));

    expect(fn () => app(BtnSnapTokenClient::class)->getAccessToken())
        ->toThrow(BtnSnapException::class, 'BTN token request could not be completed.');
});

it('refuses a production host before sending any request', function (): void {
    config(['btn.base_url' => 'https://api.btn.co.id']);
    Http::fake();

    $exitCode = Artisan::call('btn:dev-token-smoke-test');

    expect($exitCode)->not->toBe(0);
    Http::assertNothingSent();
});

it('forces a fresh authentication request for the DEV smoke test', function (): void {
    [$this->privateKeyPath] = makeBtnSigningKeyPair();
    config(['btn.private_key_path' => $this->privateKeyPath]);
    $cacheKey = 'btn:snap:access-token:' . hash('sha256', 'https://devapi.btn.co.id|oauth-test-id|partner-test-id|platform||');
    Cache::put($cacheKey, Crypt::encryptString('{"access_token":"old-token","token_type":"Bearer","expires_in":900}'), now()->addMinutes(15));
    Http::fake([
        '*' => Http::response([
            'responseCode' => '2007300',
            'responseMessage' => 'Successful',
            'accessToken' => 'fresh-token',
            'tokenType' => 'Bearer',
            'expiresIn' => '900',
        ], 200),
    ]);

    $result = app(BtnSnapTokenClient::class)->getAccessToken(forceRefresh: true);

    expect($result->authorizationHeader())->toBe('Bearer fresh-token');
    Http::assertSentCount(1);
});

it('resolves a SNAP base path to the exact official token endpoint', function (): void {
    [$this->privateKeyPath] = makeBtnSigningKeyPair();
    config([
        'btn.private_key_path' => $this->privateKeyPath,
        'btn.base_url' => 'https://devapi.btn.co.id/snap/v1',
    ]);
    Http::fake([
        '*' => Http::response([
            'responseCode' => '2007300',
            'responseMessage' => 'Successful',
            'accessToken' => 'fresh-token',
            'tokenType' => 'Bearer',
            'expiresIn' => '900',
        ], 200),
    ]);

    app(BtnSnapTokenClient::class)->getAccessToken(forceRefresh: true);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://devapi.btn.co.id/snap/v1/access-token/b2b');
});

it('reserves distinct alphanumeric external IDs', function (): void {
    $generator = app(BtnSnapExternalIdGenerator::class);

    $first = $generator->generate();
    $second = $generator->generate();

    expect($first)->toMatch('/^[A-Z0-9]{16}$/')
        ->and($second)->toMatch('/^[A-Z0-9]{16}$/')
        ->and($second)->not->toBe($first);
});
