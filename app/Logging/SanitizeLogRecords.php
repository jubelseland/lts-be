<?php

namespace App\Logging;

use App\Support\ApplicationLogSanitizer;
use Illuminate\Log\Logger;
use Monolog\LogRecord;

class SanitizeLogRecords
{
    public function __construct(private ApplicationLogSanitizer $sanitizer) {}

    public function __invoke(Logger $logger): void
    {
        $sanitizer = $this->sanitizer;

        $logger->pushProcessor(static function (LogRecord $record) use ($sanitizer): LogRecord {
            return $record->with(
                message: $sanitizer->redactText($record->message),
                context: $sanitizer->redactContext($record->context),
                extra: $sanitizer->redactContext($record->extra),
            );
        });
    }
}
