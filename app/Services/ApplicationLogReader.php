<?php

namespace App\Services;

use App\Support\ApplicationLogSanitizer;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Facades\Cache;
use SplFileObject;
use SplQueue;
use Throwable;

class ApplicationLogReader
{
    private const HEADER_PATTERN = '/^\[(?<timestamp>\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\]\s+(?<source>[A-Za-z0-9_.-]+)\.(?<level>EMERGENCY|ALERT|CRITICAL|ERROR|WARNING|NOTICE|INFO|DEBUG):\s?(?<message>.*)$/i';

    private const LEVELS = ['EMERGENCY', 'ALERT', 'CRITICAL', 'ERROR', 'WARNING', 'NOTICE', 'INFO', 'DEBUG'];

    private const SNAPSHOT_ITEMS_PER_LEVEL = 100;

    private const SNAPSHOT_TTL_SECONDS = 10;

    public function __construct(private ApplicationLogSanitizer $sanitizer) {}

    /** @return list<array{filename: string, date: string, label: string}> */
    public function availableFiles(): array
    {
        $earliest = CarbonImmutable::today()->subDays(max(0, (int) config('application_logs.retention_days', 30) - 1));
        $files = [];

        foreach (glob((string) config('application_logs.path', storage_path('logs')) . DIRECTORY_SEPARATOR . 'laravel-*.log') ?: [] as $candidate) {
            $filename = basename($candidate);
            $path = $this->safeFilePath($filename);

            if ($path === null || preg_match('/^laravel-(\d{4}-\d{2}-\d{2})\.log$/', $filename, $matches) !== 1) {
                continue;
            }

            $date = $this->parseDate($matches[1]);

            if ($date === null || ! $date->betweenIncluded($earliest, CarbonImmutable::today())) {
                continue;
            }

            $files[] = [
                'filename' => $filename,
                'date' => $date->format('Y-m-d'),
                'label' => $date->format('d M Y') . ' · ' . $filename,
            ];
        }

        usort($files, fn (array $first, array $second): int => $second['date'] <=> $first['date']);

        return $files;
    }

    /** @return list<string> */
    public function availableSources(): array
    {
        return [
            'Authentication',
            'Firebase',
            'HTTP / API',
            'Payment / BTN',
            'Platform / Superadmin',
            'PWA',
            'Queue',
            'Scheduler',
            'System',
            'Tenant Dashboard',
        ];
    }

    /** @return array<string, int> */
    public function levelCounts(): array
    {
        return $this->levelSnapshot()['counts'];
    }

    /**
     * @return array{
     *     counts: array<string, int>,
     *     entries: array<string, list<array{filename: string, offset: int, timestamp: string, level: string, source: string, source_label: string, summary: string}>>
     * }
     */
    public function levelSnapshot(): array
    {
        $cacheKey = $this->levelSnapshotCacheKey();

        try {
            return Cache::remember($cacheKey, now()->addSeconds(self::SNAPSHOT_TTL_SECONDS), fn (): array => $this->calculateLevelSnapshot());
        } catch (Throwable) {
            return $this->calculateLevelSnapshot();
        }
    }

    public function clearLevelSnapshotCache(): void
    {
        try {
            Cache::forget($this->levelSnapshotCacheKey());
        } catch (Throwable) {
            // Cache failures must not block access to application logs.
        }
    }

    private function levelSnapshotCacheKey(): string
    {
        $retentionDays = (int) config('application_logs.retention_days', 30);

        return 'application-logs.level-snapshot.' . hash('sha256', serialize([
            config('application_logs.path', storage_path('logs')),
            $retentionDays,
            CarbonImmutable::today()->toDateString(),
        ]));
    }

    /** @return LengthAwarePaginator<int, array<string, int|string>> */
    public function paginate(
        string $search = '',
        string $level = '',
        ?string $dateFrom = null,
        ?string $dateTo = null,
        int $page = 1,
        int $perPage = 25,
        ?string $filename = null,
        string $source = '',
    ): LengthAwarePaginator {
        $retentionDays = (int) config('application_logs.retention_days', 30);
        $earliest = CarbonImmutable::today()->subDays(max(0, $retentionDays - 1));
        $from = $this->parseDate($dateFrom) ?? $earliest;
        $to = $this->parseDate($dateTo) ?? CarbonImmutable::today();
        $from = $from->max($earliest);
        $to = $to->min(CarbonImmutable::today());
        $page = min(max(1, $page), 100);
        $perPage = min(max(1, $perPage), 100);
        $search = mb_substr(trim($search), 0, 100);
        $level = strtoupper($level);
        $source = mb_substr(trim($source), 0, 80);
        if (! in_array($level, self::LEVELS, true)) {
            $level = '';
        }

        if (
            $page === 1 &&
            $search === '' &&
            $source === '' &&
            ($filename === null || $filename === '') &&
            $dateFrom === null &&
            $dateTo === null
        ) {
            return $this->paginateFromLevelSnapshot($level, $perPage);
        }

        $windowSize = $page * $perPage;
        $latestEntries = new SplQueue;
        $total = 0;

        if ($from->lte($to)) {
            $selectedPath = $filename !== null && $filename !== '' ? $this->safeFilePath($filename) : null;
            $files = $filename !== null && $filename !== ''
                ? ($selectedPath === null ? [] : [$selectedPath])
                : $this->logFiles($from, $to);
            $canReadHeadersOnly = $search === '' && $source === '';

            foreach ($files as $file) {
                $entries = $canReadHeadersOnly ? $this->readHeaders($file) : $this->readEntries($file, $level);

                foreach ($entries as $entry) {
                    $detail = $canReadHeadersOnly ? '' : $this->sanitizer->redactText($entry['detail']);
                    $sourceLabel = $entry['source_label'] ?? $this->sourceLabel($entry['source'], $entry['summary']);

                    if ($level !== '' && $entry['level'] !== $level) {
                        continue;
                    }

                    if ($source !== '' && $sourceLabel !== $source) {
                        continue;
                    }

                    if ($search !== '' && stripos($detail, $search) === false) {
                        continue;
                    }

                    $total++;
                    $latestEntries->enqueue([
                        'filename' => $entry['filename'],
                        'offset' => $entry['offset'],
                        'timestamp' => $entry['timestamp'],
                        'level' => $entry['level'],
                        'source' => $entry['source'],
                        'source_label' => $sourceLabel,
                        'summary' => mb_substr($this->summaryForList($entry['summary']), 0, 300),
                    ]);

                    if ($latestEntries->count() > $windowSize) {
                        $latestEntries->dequeue();
                    }
                }
            }
        }

        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($page, $lastPage);
        $latestEntries = iterator_to_array($latestEntries, false);
        $end = count($latestEntries) - (($page - 1) * $perPage);
        $start = max(0, $end - $perPage);
        $items = array_reverse(array_slice($latestEntries, $start, max(0, $end - $start)));

        return new Paginator($items, $total, $perPage, $page, [
            'path' => request()->url(),
            'query' => request()->query(),
        ]);
    }

    /** @return array{timestamp: string, level: string, source: string, source_label: string, summary: string, detail: string, json_context: string|null}|null */
    public function find(string $filename, int $offset): ?array
    {
        $path = $this->safeFilePath($filename);

        if ($path === null || $offset < 0 || $offset >= (int) filesize($path)) {
            return null;
        }

        try {
            $file = new SplFileObject($path, 'rb');
            $file->fseek($offset);
            $firstLine = $file->fgets();

            if (! is_string($firstLine) || preg_match(self::HEADER_PATTERN, rtrim($firstLine, "\r\n"), $matches) !== 1) {
                return null;
            }

            $detail = rtrim($firstLine, "\r\n");
            $maximumBytes = (int) config('application_logs.max_entry_bytes', 262144);

            while (! $file->eof() && strlen($detail) < $maximumBytes) {
                $lineOffset = $file->ftell();
                $line = $file->fgets();

                if (! is_string($line) || preg_match(self::HEADER_PATTERN, rtrim($line, "\r\n")) === 1) {
                    $file->fseek($lineOffset);

                    break;
                }

                $detail .= "\n" . rtrim($line, "\r\n");
            }

            $safeDetail = $this->sanitizer->redactText($detail);
            $jsonContext = $this->extractJsonContext($matches['message']);

            return [
                'timestamp' => $matches['timestamp'],
                'level' => strtoupper($matches['level']),
                'source' => $matches['source'],
                'source_label' => $this->sourceLabel($matches['source'], $safeDetail),
                'summary' => $jsonContext['message'],
                'detail' => $safeDetail,
                'json_context' => $jsonContext['json'],
            ];
        } catch (Throwable) {
            return null;
        }
    }

    /** @return iterable<array{filename: string, offset: int, timestamp: string, level: string, source: string, source_label: string, summary: string}> */
    private function readHeaders(string $path): iterable
    {
        try {
            $file = new SplFileObject($path, 'rb');
            $filename = basename($path);

            while (! $file->eof()) {
                $offset = $file->ftell();
                $line = $file->fgets();

                if (! is_string($line) || preg_match(self::HEADER_PATTERN, rtrim($line, "\r\n"), $matches) !== 1) {
                    continue;
                }

                $summary = $this->summaryForList($matches['message']);

                yield [
                    'filename' => $filename,
                    'offset' => $offset,
                    'timestamp' => $matches['timestamp'],
                    'level' => strtoupper($matches['level']),
                    'source' => $matches['source'],
                    'source_label' => $this->sourceLabel($matches['source'], $summary),
                    'summary' => $summary,
                ];
            }
        } catch (Throwable) {
            return;
        }
    }

    /** @return iterable<array{filename: string, offset: int, timestamp: string, level: string, source: string, source_label: string, summary: string, detail: string}> */
    private function readEntries(string $path, string $level = ''): iterable
    {
        try {
            $file = new SplFileObject($path, 'rb');
            $filename = basename($path);
            $current = null;
            $maximumBytes = (int) config('application_logs.max_entry_bytes', 262144);

            while (! $file->eof()) {
                $offset = $file->ftell();
                $line = $file->fgets();

                if (! is_string($line)) {
                    break;
                }

                $line = rtrim($line, "\r\n");
                if (preg_match(self::HEADER_PATTERN, $line, $matches) === 1) {
                    if ($current !== null) {
                        yield $this->makeEntry($filename, $current);
                    }

                    $current = [
                        'offset' => $offset,
                        'timestamp' => $matches['timestamp'],
                        'level' => strtoupper($matches['level']),
                        'source' => $matches['source'],
                        'summary' => $matches['message'],
                        'detail' => $line,
                    ];

                    if ($level !== '' && $current['level'] !== $level) {
                        $current = null;
                    }

                    continue;
                }

                if ($current !== null && strlen($current['detail']) < $maximumBytes) {
                    $current['detail'] .= "\n" . $line;
                }
            }

            if ($current !== null) {
                yield $this->makeEntry($filename, $current);
            }
        } catch (Throwable) {
            return;
        }
    }

    /** @param array{offset: int, timestamp: string, level: string, source: string, summary: string, detail: string} $entry
     * @return array{filename: string, offset: int, timestamp: string, level: string, source: string, source_label: string, summary: string, detail: string}
     */
    private function makeEntry(string $filename, array $entry): array
    {
        if (strlen($entry['detail']) >= (int) config('application_logs.max_entry_bytes', 262144)) {
            $entry['detail'] .= "\n[DETAIL TRUNCATED]";
        }

        $sourceLabel = $this->sourceLabel($entry['source'], $this->sanitizer->redactText($entry['detail']));

        return ['filename' => $filename, 'source_label' => $sourceLabel] + $entry;
    }

    private function summaryForList(string $message): string
    {
        if (strpbrk($message, '{[') !== false) {
            return $this->extractJsonContext($message)['message'];
        }

        return $this->sanitizer->redactText($message);
    }

    /** @return LengthAwarePaginator<int, array<string, int|string>> */
    private function paginateFromLevelSnapshot(string $level, int $perPage): LengthAwarePaginator
    {
        $snapshot = $this->levelSnapshot();
        $total = $level === '' ? array_sum($snapshot['counts']) : ($snapshot['counts'][$level] ?? 0);

        if ($level !== '') {
            $entries = $snapshot['entries'][$level] ?? [];
        } else {
            $entries = [];

            foreach ($snapshot['entries'] as $levelEntries) {
                $entries = array_merge($entries, $levelEntries);
            }

            usort($entries, static fn (array $first, array $second): int => [$second['timestamp'], $second['filename'], $second['offset']] <=> [$first['timestamp'], $first['filename'], $first['offset']]);
        }

        return new Paginator(array_slice($entries, 0, $perPage), $total, $perPage, 1, [
            'path' => request()->url(),
            'query' => request()->query(),
        ]);
    }

    /**
     * @return array{
     *     counts: array<string, int>,
     *     entries: array<string, list<array{filename: string, offset: int, timestamp: string, level: string, source: string, source_label: string, summary: string}>>
     * }
     */
    private function calculateLevelSnapshot(): array
    {
        $earliest = CarbonImmutable::today()->subDays(max(0, (int) config('application_logs.retention_days', 30) - 1));
        $counts = array_fill_keys(self::LEVELS, 0);
        $recentByLevel = array_map(static fn (): SplQueue => new SplQueue, array_flip(self::LEVELS));

        foreach ($this->logFiles($earliest, CarbonImmutable::today()) as $path) {
            foreach ($this->readHeaders($path) as $entry) {
                $level = $entry['level'];
                $counts[$level]++;
                $recentByLevel[$level]->enqueue($entry);

                if ($recentByLevel[$level]->count() > self::SNAPSHOT_ITEMS_PER_LEVEL) {
                    $recentByLevel[$level]->dequeue();
                }
            }
        }

        $entries = [];

        foreach ($recentByLevel as $level => $recentEntries) {
            $entries[$level] = array_reverse(iterator_to_array($recentEntries, false));
        }

        return [
            'counts' => $counts,
            'entries' => $entries,
        ];
    }

    private function sourceLabel(string $channel, string $detail): string
    {
        $text = mb_strtolower($channel . ' ' . $detail);

        return match (true) {
            str_contains($text, 'superadmin'), str_contains($text, 'platform') => 'Platform / Superadmin',
            str_contains($text, 'firebase'), str_contains($text, 'fcm'), str_contains($text, 'messaging') => 'Firebase',
            str_contains($text, 'btn'), str_contains($text, 'payment'), str_contains($text, 'virtual account') => 'Payment / BTN',
            str_contains($text, 'queue'), str_contains($text, 'worker'), str_contains($text, 'job') => 'Queue',
            str_contains($text, 'scheduler'), str_contains($text, 'scheduled task'), str_contains($text, 'schedule:') => 'Scheduler',
            str_contains($text, 'pwa') => 'PWA',
            str_contains($text, 'api'), str_contains($text, 'http'), str_contains($text, 'request') => 'HTTP / API',
            str_contains($text, 'login'), str_contains($text, 'auth'), str_contains($text, 'password') => 'Authentication',
            str_contains($text, 'tenant'), str_contains($text, 'filament') => 'Tenant Dashboard',
            default => 'System',
        };
    }

    /** @return list<string> */
    private function logFiles(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $directory = realpath((string) config('application_logs.path', storage_path('logs')));

        if ($directory === false) {
            return [];
        }

        $files = [];

        foreach (glob($directory . DIRECTORY_SEPARATOR . 'laravel-*.log') ?: [] as $candidate) {
            if (preg_match('/^laravel-(\d{4}-\d{2}-\d{2})\.log$/', basename($candidate), $matches) !== 1) {
                continue;
            }

            $date = $this->parseDate($matches[1]);
            $safePath = $this->safeFilePath(basename($candidate));

            if ($date !== null && $safePath !== null && $date->betweenIncluded($from, $to)) {
                $files[] = $safePath;
            }
        }

        sort($files);

        return $files;
    }

    private function safeFilePath(string $filename): ?string
    {
        if (preg_match('/^laravel-(\d{4}-\d{2}-\d{2})\.log$/', $filename, $matches) !== 1) {
            return null;
        }

        $date = $this->parseDate($matches[1]);
        $retentionDays = (int) config('application_logs.retention_days', 30);
        $earliest = CarbonImmutable::today()->subDays(max(0, $retentionDays - 1));

        if ($date === null || ! $date->betweenIncluded($earliest, CarbonImmutable::today())) {
            return null;
        }

        $directory = realpath((string) config('application_logs.path', storage_path('logs')));
        $candidate = (string) config('application_logs.path', storage_path('logs')) . DIRECTORY_SEPARATOR . $filename;
        $path = realpath($candidate);

        if ($directory === false || $path === false || is_link($candidate)) {
            return null;
        }

        return str_starts_with($path, $directory . DIRECTORY_SEPARATOR) && is_file($path) ? $path : null;
    }

    private function parseDate(?string $date): ?CarbonImmutable
    {
        if (! is_string($date) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return null;
        }

        try {
            $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $date, config('app.timezone'));

            return $parsed !== false && $parsed->format('Y-m-d') === $date ? $parsed : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array{message: string, json: string|null} */
    private function extractJsonContext(string $message): array
    {
        $messageLength = strlen($message);

        for ($offset = 0; $offset < $messageLength; $offset++) {
            if (! in_array($message[$offset], ['{', '['], true)) {
                continue;
            }

            try {
                $decoded = json_decode(trim(substr($message, $offset)), true, 512, JSON_THROW_ON_ERROR);

                if (! is_array($decoded)) {
                    continue;
                }

                $safeJson = $this->sanitizer->redactValue($decoded);
                $prettyJson = json_encode(
                    $safeJson,
                    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
                );

                return [
                    'message' => rtrim($this->sanitizer->redactText(substr($message, 0, $offset))),
                    'json' => $prettyJson,
                ];
            } catch (Throwable) {
                continue;
            }
        }

        return ['message' => $this->sanitizer->redactText($message), 'json' => null];
    }
}
