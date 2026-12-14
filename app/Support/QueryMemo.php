<?php

namespace App\Support;

use Closure;

/**
 * Remembers read results for one request, grouped by the table they come from.
 *
 * A write that mentions the table drops them, and so does any transaction boundary,
 * so code that writes or locks rows always works with fresh data.
 */
final class QueryMemo
{
    /** @var array<string, array<string, mixed>> */
    private array $values = [];

    /**
     * @template TValue
     *
     * @param  Closure(): TValue  $resolve
     * @return TValue
     */
    public function remember(string $table, string $key, Closure $resolve): mixed
    {
        if (! array_key_exists($key, $this->values[$table] ?? [])) {
            $this->values[$table][$key] = $resolve();
        }

        return $this->values[$table][$key];
    }

    public function forgetWrittenBy(string $sql): void
    {
        if ($this->values === [] || preg_match('/^\s*select\b/i', $sql) === 1) {
            return;
        }

        foreach (array_keys($this->values) as $table) {
            if (str_contains($sql, $table)) {
                unset($this->values[$table]);
            }
        }
    }

    public function flush(): void
    {
        $this->values = [];
    }
}
