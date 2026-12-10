<?php

namespace App\Imports;

use App\Enums\ImportKind;

/**
 * Teks dan kolom tampilan untuk wizard import pada satu halaman.
 */
final readonly class ImportWizardConfig
{
    /**
     * @param  array<int, array{label: string, key: string, strong?: bool, mono?: bool}>  $columns  kolom tabel preview
     */
    public function __construct(
        public ImportKind $kind,
        public string $modalHeading,
        public string $modalDescription,
        public string $templateUrl,
        public string $templateDescription,
        public string $uploadDescription,
        public string $fileLabel,
        public string $uploadHelper,
        public string $submitLabel,
        public array $columns,
        public string $previewHint = '',
        public string $readyLabel = 'Siap diimpor',
        public ?string $refreshEvent = null,
    ) {}
}
