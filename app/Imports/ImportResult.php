<?php

namespace App\Imports;

/**
 * Hasil penulisan baris valid ke database.
 */
final readonly class ImportResult
{
    /**
     * @param  array<int, array{index: int, row_number: int, message: string}>  $failures  baris valid yang gagal saat ditulis
     */
    public function __construct(
        public int $imported,
        public array $failures = [],
    ) {}
}
