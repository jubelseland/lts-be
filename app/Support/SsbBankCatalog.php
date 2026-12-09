<?php

namespace App\Support;

/**
 * Bank list for payout accounts and the card colour of the Dompet Digital page.
 */
final class SsbBankCatalog
{
    /** @var array<string, string> */
    private const array BANK_CODES = [
        'Bank Central Asia (BCA)' => 'BCA',
        'Bank Rakyat Indonesia (BRI)' => 'BRI',
        'Bank Negara Indonesia (BNI)' => 'BNI',
        'Bank Mandiri' => 'MANDIRI',
        'Bank Tabungan Negara (BTN)' => 'BTN',
        'Bank Syariah Indonesia (BSI)' => 'BSI',
        'CIMB Niaga' => 'CIMB',
        'Bank Danamon' => 'DANAMON',
        'Bank Permata' => 'PERMATA',
        'OCBC Indonesia' => 'OCBC',
        'Maybank Indonesia' => 'MAYBANK',
        'Bank Panin' => 'PANIN',
        'Bank Mega' => 'MEGA',
        'Bank Sinarmas' => 'SINARMAS',
        'Bank Jago' => 'JAGO',
        'BTPN / Jenius' => 'BTPN',
        'Bank Muamalat' => 'MUAMALAT',
        'Bank BJB' => 'BJB',
        'Bank DKI' => 'DKI',
        'Bank Jateng' => 'JATENG',
        'Bank Jatim' => 'JATIM',
        'Bank Kalbar' => 'KALBAR',
        'Bank Kaltimtara' => 'KALTIMTARA',
        'Bank Nagari' => 'NAGARI',
        'Bank Sumut' => 'SUMUT',
        'Bank Sulselbar' => 'SULSELBAR',
    ];

    /**
     * Options for a bank select. A bank name saved earlier as free text stays selectable.
     *
     * @return array<string, string>
     */
    public static function options(?string $currentBankName = null): array
    {
        $names = array_keys(self::BANK_CODES);

        if (filled($currentBankName) && ! in_array($currentBankName, $names, true)) {
            array_unshift($names, $currentBankName);
        }

        return array_combine($names, $names);
    }

    public static function codeForName(string $bankName): ?string
    {
        $name = trim($bankName);

        if (isset(self::BANK_CODES[$name])) {
            return self::BANK_CODES[$name];
        }

        $normalized = strtoupper($name);
        $codes = array_values(self::BANK_CODES);

        if (in_array($normalized, $codes, true)) {
            return $normalized;
        }

        foreach ($codes as $code) {
            if (preg_match('/\b' . preg_quote($code, '/') . '\b/', $normalized) === 1) {
                return $code;
            }
        }

        return null;
    }

    public static function cardTheme(string $bankName): string
    {
        $code = self::codeForName($bankName);

        return $code === null ? 'default' : strtolower($code);
    }

    /** Visual default only; the payout account does not identify the debit network. */
    public static function cardArtwork(string $bankName): ?string
    {
        return match (self::codeForName($bankName)) {
            'BCA', 'BNI', 'BRI' => 'mastercard',
            'MANDIRI' => 'visa',
            default => null,
        };
    }
}
