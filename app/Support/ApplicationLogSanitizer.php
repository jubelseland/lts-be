<?php

namespace App\Support;

use DateTimeInterface;
use Throwable;

class ApplicationLogSanitizer
{
    private const SENSITIVE_KEY_PATTERN = '/(?:pass(?:word|wd)?|secret|token|authorization|cookie|session|csrf|jwt|api[_-]?key|private[_-]?key|access[_-]?key|credential|client[_-]?(?:secret|token)|signature|otp|pin|cvv|card[_-]?number|bank[_-]?account)/i';

    public function redactText(string $value): string
    {
        $value = preg_replace_callback(
            '/\b(Bearer|Basic)\s+[^\s,;]+/i',
            static fn (array $matches): string => $matches[1] . ' [REDACTED]',
            $value,
        ) ?? $value;

        $value = preg_replace_callback(
            "~([\"']?\\b(?:pass(?:word|wd)?|secret|token|authorization|cookie|set-cookie|session|csrf|jwt|api[_-]?key|private[_-]?key|access[_-]?key|credential|client[_-]?(?:secret|token)|signature|otp|pin|cvv|card[_-]?number|bank[_-]?account)[\"']?\\s*[:=]\\s*)(?:\"[^\"]*\"|'[^']*'|[^\\s,;}\\]]+)~i",
            static fn (array $matches): string => $matches[1] . '[REDACTED]',
            $value,
        ) ?? $value;

        return preg_replace(
            '/-----BEGIN (?:RSA |EC |OPENSSH )?PRIVATE KEY-----.+?-----END (?:RSA |EC |OPENSSH )?PRIVATE KEY-----/s',
            '[REDACTED PRIVATE KEY]',
            $value,
        ) ?? $value;
    }

    /** @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    public function redactContext(array $context): array
    {
        $redacted = [];

        foreach ($context as $key => $value) {
            $redacted[$key] = preg_match(self::SENSITIVE_KEY_PATTERN, (string) $key) === 1
                ? '[REDACTED]'
                : $this->redactValue($value);
        }

        return $redacted;
    }

    public function redactValue(mixed $value): mixed
    {
        if (is_string($value)) {
            return $this->redactText($value);
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format(DATE_ATOM);
        }

        if ($value instanceof Throwable) {
            return [
                'class' => $value::class,
                'message' => $this->redactText($value->getMessage()),
                'code' => $value->getCode(),
                'file' => $value->getFile(),
                'line' => $value->getLine(),
                'trace' => $this->redactText($value->getTraceAsString()),
            ];
        }

        if (is_array($value)) {
            return $this->redactContext($value);
        }

        if (is_object($value)) {
            return [
                'class' => $value::class,
                'data' => $this->redactContext(get_object_vars($value)),
            ];
        }

        if (is_resource($value)) {
            return '[RESOURCE OMITTED]';
        }

        return $value;
    }
}
