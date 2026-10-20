<?php

namespace App\Exceptions;

use RuntimeException;

class BtnSnapException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $httpStatus = null,
        public readonly ?string $responseCode = null,
        public readonly ?string $responseMessage = null,
    ) {
        parent::__construct($message);
    }
}
