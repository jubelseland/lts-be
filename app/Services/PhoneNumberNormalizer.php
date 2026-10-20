<?php

namespace App\Services;

use App\Exceptions\PhoneNumberValidationException;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

final class PhoneNumberNormalizer
{
    private PhoneNumberUtil $phoneNumberUtil;

    public function __construct()
    {
        $this->phoneNumberUtil = PhoneNumberUtil::getInstance();
    }

    public function normalize(string $phone, ?string $region = null): string
    {
        $input = trim($phone);

        if ($input === '') {
            throw new PhoneNumberValidationException('empty');
        }

        if (preg_match('/^\+?[0-9\s().-]+$/u', $input) !== 1) {
            throw new PhoneNumberValidationException('malformed');
        }

        $region = $this->normalizeRegion($region);

        if (! str_starts_with($input, '+') && $region === null) {
            throw new PhoneNumberValidationException('region_required');
        }

        try {
            $number = $this->phoneNumberUtil->parse($input, $region);
        } catch (NumberParseException) {
            throw new PhoneNumberValidationException('unparseable');
        }

        if (! $this->phoneNumberUtil->isPossibleNumber($number)) {
            throw new PhoneNumberValidationException('impossible');
        }

        if (! $this->phoneNumberUtil->isValidNumber($number)) {
            throw new PhoneNumberValidationException('invalid');
        }

        return $this->phoneNumberUtil->format($number, PhoneNumberFormat::E164);
    }

    public function normalizeRegion(?string $region): ?string
    {
        if ($region === null || trim($region) === '') {
            return null;
        }

        $normalizedRegion = strtoupper(trim($region));

        if (preg_match('/^[A-Z]{2}$/', $normalizedRegion) !== 1
            || ! in_array($normalizedRegion, $this->phoneNumberUtil->getSupportedRegions(), true)) {
            throw new PhoneNumberValidationException('invalid_region');
        }

        return $normalizedRegion;
    }
}
