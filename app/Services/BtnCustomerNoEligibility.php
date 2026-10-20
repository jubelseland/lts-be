<?php

namespace App\Services;

use App\DTOs\BtnCustomerNoEligibilityResult;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

final class BtnCustomerNoEligibility
{
    private PhoneNumberUtil $phoneNumberUtil;

    public function __construct()
    {
        $this->phoneNumberUtil = PhoneNumberUtil::getInstance();
    }

    public function evaluate(string $e164): BtnCustomerNoEligibilityResult
    {
        if (preg_match('/^\+[1-9][0-9]{1,14}$/', $e164) !== 1) {
            return new BtnCustomerNoEligibilityResult(false, null, 'invalid_e164');
        }

        try {
            $number = $this->phoneNumberUtil->parse($e164, null);
        } catch (NumberParseException) {
            return new BtnCustomerNoEligibilityResult(false, null, 'invalid_e164');
        }

        if (! $this->phoneNumberUtil->isValidNumber($number)
            || $this->phoneNumberUtil->format($number, PhoneNumberFormat::E164) !== $e164) {
            return new BtnCustomerNoEligibilityResult(false, null, 'invalid_e164');
        }

        if ($number->getCountryCode() !== 62) {
            return new BtnCustomerNoEligibilityResult(false, null, 'unsupported_country');
        }

        $nationalNumber = preg_replace(
            '/\D+/',
            '',
            $this->phoneNumberUtil->format($number, PhoneNumberFormat::NATIONAL),
        );

        if (! is_string($nationalNumber) || preg_match('/^08[0-9]{10}$/', $nationalNumber) !== 1) {
            return new BtnCustomerNoEligibilityResult(false, null, 'unsupported_indonesian_phone_format');
        }

        return new BtnCustomerNoEligibilityResult(true, $nationalNumber, 'eligible');
    }
}
