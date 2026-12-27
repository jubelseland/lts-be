<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when an address asks for a new code too soon or too often. Mailbox quotas are small,
 * so these limits protect real users' codes from being crowded out.
 */
class OneTimeCodeThrottledException extends RuntimeException
{
    public function __construct(public readonly int $retryAfterSeconds)
    {
        parent::__construct($this->userMessage());
    }

    public function userMessage(): string
    {
        if ($this->retryAfterSeconds <= 60) {
            return "Tunggu {$this->retryAfterSeconds} detik sebelum meminta kode baru.";
        }

        $minutes = (int) ceil($this->retryAfterSeconds / 60);

        return "Terlalu banyak permintaan kode untuk email ini. Coba lagi dalam {$minutes} menit.";
    }
}
