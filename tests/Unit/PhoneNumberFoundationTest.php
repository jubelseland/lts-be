<?php

use App\Exceptions\PhoneNumberValidationException;
use App\Services\BtnCustomerNoEligibility;
use App\Services\PhoneNumberNormalizer;

it('normalizes Indonesian local, country-code, and international forms equivalently with explicit ID context', function (): void {
    $normalizer = app(PhoneNumberNormalizer::class);

    expect($normalizer->normalize('0812 3456 7890', 'ID'))->toBe('+6281234567890')
        ->and($normalizer->normalize('6281234567890', 'ID'))->toBe('+6281234567890')
        ->and($normalizer->normalize('+62 812-3456-7890'))->toBe('+6281234567890');
});

it('normalizes valid international numbers and formatted inputs to E164', function (): void {
    $normalizer = app(PhoneNumberNormalizer::class);

    expect($normalizer->normalize('+1 (650) 253-0000'))->toBe('+16502530000')
        ->and($normalizer->normalize('020 7031 3000', 'GB'))->toBe('+442070313000')
        ->and($normalizer->normalize('+44 20 7031 3000'))->toBe('+442070313000');
});

it('rejects ambiguous region, malformed, impossible, and unsupported region inputs predictably', function (): void {
    $normalizer = app(PhoneNumberNormalizer::class);

    expect(fn () => $normalizer->normalize('081234567890'))
        ->toThrow(PhoneNumberValidationException::class)
        ->and(fn () => $normalizer->normalize('not a phone', 'ID'))
        ->toThrow(PhoneNumberValidationException::class)
        ->and(fn () => $normalizer->normalize('123', 'ID'))
        ->toThrow(PhoneNumberValidationException::class)
        ->and(fn () => $normalizer->normalize('081234567890', 'ZZ'))
        ->toThrow(PhoneNumberValidationException::class);

    try {
        $normalizer->normalize('081234567890');
    } catch (PhoneNumberValidationException $exception) {
        expect($exception->reason)->toBe('region_required');
    }
});

it('does not truncate international numbers into a BTN customer number', function (): void {
    $normalizer = app(PhoneNumberNormalizer::class);
    $eligibility = app(BtnCustomerNoEligibility::class);
    $e164 = $normalizer->normalize('+44 20 7031 3000');
    $result = $eligibility->evaluate($e164);

    expect($e164)->toBe('+442070313000')
        ->and($result->eligible)->toBeFalse()
        ->and($result->customerNo)->toBeNull()
        ->and($result->reason)->toBe('unsupported_country');
});

it('accepts only the agreed twelve-digit Indonesian local mobile representation for BTN customerNo', function (): void {
    $eligibility = app(BtnCustomerNoEligibility::class);

    $eligible = $eligibility->evaluate('+6281234567890');
    $tooShortForTheAgreedCustomerNo = $eligibility->evaluate('+628123456789');

    expect($eligible->eligible)->toBeTrue()
        ->and($eligible->customerNo)->toBe('081234567890')
        ->and(strlen($eligible->customerNo))->toBe(12)
        ->and($tooShortForTheAgreedCustomerNo->eligible)->toBeFalse()
        ->and($tooShortForTheAgreedCustomerNo->customerNo)->toBeNull()
        ->and($tooShortForTheAgreedCustomerNo->reason)->toBe('unsupported_indonesian_phone_format');
});

it('returns deterministic E164 output for repeated normalization', function (): void {
    $normalizer = app(PhoneNumberNormalizer::class);

    expect($normalizer->normalize('+1 650-253-0000'))
        ->toBe($normalizer->normalize('+1 650-253-0000'));
});
