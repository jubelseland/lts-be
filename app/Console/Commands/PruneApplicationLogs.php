<?php

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('application-logs:prune')]
#[Description('Remove application log files outside retention and disk limits.')]
class PruneApplicationLogs extends Command
{
    public function handle(): int
    {
        $directory = realpath((string) config('application_logs.path', storage_path('logs')));

        if ($directory === false) {
            $this->info('Application log directory does not exist.');

            return self::SUCCESS;
        }

        $retentionDays = (int) config('application_logs.retention_days', 30);
        $cutoff = CarbonImmutable::today()->subDays(max(0, $retentionDays - 1))->format('Y-m-d');
        $files = [];

        foreach (glob($directory . DIRECTORY_SEPARATOR . 'laravel-*.log') ?: [] as $candidate) {
            if (is_link($candidate) || preg_match('/^laravel-(\d{4}-\d{2}-\d{2})\.log$/', basename($candidate), $matches) !== 1) {
                continue;
            }

            $path = realpath($candidate);
            if ($path === false || ! str_starts_with($path, $directory . DIRECTORY_SEPARATOR) || ! is_file($path)) {
                continue;
            }

            $files[] = ['path' => $path, 'date' => $matches[1], 'size' => (int) filesize($path)];
        }

        $deleted = 0;
        foreach ($files as $index => $file) {
            if ($file['date'] >= $cutoff) {
                continue;
            }

            if (@unlink($file['path'])) {
                $deleted++;
                unset($files[$index]);
            }
        }

        $totalBytes = array_sum(array_column($files, 'size'));
        $maximumBytes = (int) config('application_logs.max_disk_mb', 1024) * 1024 * 1024;
        usort($files, static fn (array $left, array $right): int => strcmp($left['date'], $right['date']));

        foreach ($files as $file) {
            if ($totalBytes <= $maximumBytes) {
                break;
            }

            if ($file['date'] >= CarbonImmutable::today()->format('Y-m-d')) {
                continue;
            }

            if (@unlink($file['path'])) {
                $totalBytes -= $file['size'];
                $deleted++;
            }
        }

        $this->info("Pruned {$deleted} application log file(s).");

        if ($totalBytes > $maximumBytes) {
            $this->warn('The current-day log exceeds the configured disk ceiling and was kept active.');
        }

        return self::SUCCESS;
    }
}
