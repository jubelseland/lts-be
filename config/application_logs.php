<?php

return [
    'path' => storage_path('logs'),
    'retention_days' => max(1, (int) env('LOG_DAILY_DAYS', 30)),
    'max_disk_mb' => max(64, (int) env('LOG_MAX_DISK_MB', 1024)),
    'max_entry_bytes' => 262144,
];
