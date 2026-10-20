<?php

namespace App\DTOs;

use LogicException;

/**
 * Internal-only payment notification produced after a trusted inbound verifier succeeds.
 * No HTTP route or request mapper may construct this DTO from unverified input.
 */
final readonly class VerifiedBtnPaymentNotification
{
    private function __construct(
        public string $merchantOwnerType,
        public string $merchantOwnerKey,
        public string $partnerServiceId,
        public string $customerNo,
        public string $virtualAccountNo,
        public string $paymentRequestId,
        public ?string $trxId,
        public ?string $paidAmount,
        public ?string $paidCurrency,
        public ?string $totalAmount,
        public ?string $totalCurrency,
        public ?string $trxDateTime = null,
        public ?string $referenceNo = null,
        public ?string $journalNum = null,
        public ?string $channelCode = null,
        public ?string $sourceBankCode = null,
        public ?string $flagAdvise = null,
    ) {}

    /** @param array<string, scalar|null> $fields */
    public static function fromTestFixture(array $fields): self
    {
        if (! app()->environment('testing')) {
            throw new LogicException('Synthetic verified BTN notifications are available only in the test environment.');
        }

        return new self(
            merchantOwnerType: (string) ($fields['merchantOwnerType'] ?? ''),
            merchantOwnerKey: (string) ($fields['merchantOwnerKey'] ?? ''),
            partnerServiceId: (string) ($fields['partnerServiceId'] ?? ''),
            customerNo: (string) ($fields['customerNo'] ?? ''),
            virtualAccountNo: (string) ($fields['virtualAccountNo'] ?? ''),
            paymentRequestId: (string) ($fields['paymentRequestId'] ?? ''),
            trxId: isset($fields['trxId']) ? (string) $fields['trxId'] : null,
            paidAmount: isset($fields['paidAmount']) ? (string) $fields['paidAmount'] : null,
            paidCurrency: isset($fields['paidCurrency']) ? (string) $fields['paidCurrency'] : null,
            totalAmount: isset($fields['totalAmount']) ? (string) $fields['totalAmount'] : null,
            totalCurrency: isset($fields['totalCurrency']) ? (string) $fields['totalCurrency'] : null,
            trxDateTime: isset($fields['trxDateTime']) ? (string) $fields['trxDateTime'] : null,
            referenceNo: isset($fields['referenceNo']) ? (string) $fields['referenceNo'] : null,
            journalNum: isset($fields['journalNum']) ? (string) $fields['journalNum'] : null,
            channelCode: isset($fields['channelCode']) ? (string) $fields['channelCode'] : null,
            sourceBankCode: isset($fields['sourceBankCode']) ? (string) $fields['sourceBankCode'] : null,
            flagAdvise: isset($fields['flagAdvise']) ? (string) $fields['flagAdvise'] : null,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromAuthenticatedCallback(array $payload, string $merchantOwnerType, string $merchantOwnerKey): self
    {
        $paidAmount = is_array($payload['paidAmount'] ?? null) ? $payload['paidAmount'] : [];
        $totalAmount = is_array($payload['totalAmount'] ?? null) ? $payload['totalAmount'] : [];

        return new self(
            merchantOwnerType: $merchantOwnerType,
            merchantOwnerKey: $merchantOwnerKey,
            partnerServiceId: self::scalarString($payload['partnerServiceId'] ?? null) ?? '',
            customerNo: self::scalarString($payload['customerNo'] ?? null) ?? '',
            virtualAccountNo: self::scalarString($payload['virtualAccountNo'] ?? null) ?? '',
            paymentRequestId: self::scalarString($payload['paymentRequestId'] ?? null) ?? '',
            trxId: self::scalarString($payload['trxId'] ?? null),
            paidAmount: self::scalarString($paidAmount['value'] ?? null),
            paidCurrency: self::scalarString($paidAmount['currency'] ?? null),
            totalAmount: self::scalarString($totalAmount['value'] ?? null),
            totalCurrency: self::scalarString($totalAmount['currency'] ?? null),
            trxDateTime: self::scalarString($payload['trxDateTime'] ?? null),
            referenceNo: self::scalarString($payload['referenceNo'] ?? null),
            journalNum: self::scalarString($payload['journalNum'] ?? null),
            channelCode: self::scalarString($payload['channelCode'] ?? null),
            sourceBankCode: self::scalarString($payload['sourceBankCode'] ?? null),
            flagAdvise: self::scalarString($payload['flagAdvise'] ?? null),
        );
    }

    public function normalizedPartnerServiceId(): string
    {
        $partnerServiceId = trim($this->partnerServiceId);

        return ctype_digit($partnerServiceId) ? str_pad($partnerServiceId, 8, ' ', STR_PAD_LEFT) : $partnerServiceId;
    }

    public function normalizedVirtualAccountNo(): string
    {
        return trim($this->virtualAccountNo);
    }

    public function normalizedCustomerNo(): string
    {
        return trim($this->customerNo);
    }

    public function notificationFingerprint(): string
    {
        $fields = [
            'partnerServiceId' => $this->normalizedPartnerServiceId(),
            'customerNo' => $this->normalizedCustomerNo(),
            'virtualAccountNo' => $this->normalizedVirtualAccountNo(),
            'paymentRequestId' => $this->paymentRequestId,
            'trxId' => $this->trxId,
            'paidAmount' => $this->paidAmount,
            'paidCurrency' => $this->paidCurrency,
            'totalAmount' => $this->totalAmount,
            'totalCurrency' => $this->totalCurrency,
            'trxDateTime' => $this->trxDateTime,
            'referenceNo' => $this->referenceNo,
            'journalNum' => $this->journalNum,
            'channelCode' => $this->channelCode,
            'sourceBankCode' => $this->sourceBankCode,
            'flagAdvise' => $this->flagAdvise,
        ];

        return hash('sha256', json_encode($fields, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    public function eventKey(): string
    {
        $identity = [
            $this->merchantOwnerType,
            $this->merchantOwnerKey,
            $this->normalizedPartnerServiceId(),
            $this->normalizedVirtualAccountNo(),
            $this->paymentRequestId,
        ];

        return hash('sha256', json_encode($identity, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private static function scalarString(mixed $value): ?string
    {
        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : null;
    }
}
