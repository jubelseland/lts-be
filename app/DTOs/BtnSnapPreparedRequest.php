<?php

namespace App\DTOs;

final readonly class BtnSnapPreparedRequest
{
    /**
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public string $method,
        public string $path,
        public string $body,
        private array $headers,
    ) {}

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    public function __debugInfo(): array
    {
        $headers = $this->headers;
        foreach (['Authorization', 'X-SIGNATURE'] as $sensitiveHeader) {
            if (isset($headers[$sensitiveHeader])) {
                $headers[$sensitiveHeader] = '[redacted]';
            }
        }

        return [
            'method' => $this->method,
            'path' => $this->path,
            'body' => '[omitted]',
            'headers' => $headers,
        ];
    }
}
