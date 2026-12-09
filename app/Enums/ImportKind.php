<?php

namespace App\Enums;

use App\Exports\EmployeeImportTemplateSheet;
use App\Exports\GlobalSquadStudentImportTemplateSheet;
use App\Exports\StudentImportTemplateSheet;
use App\Imports\AbstractImportPreviewer;
use App\Imports\Contracts\ImportsPreparedRows;
use App\Imports\EmployeeImport;
use App\Imports\EmployeeImportPreviewer;
use App\Imports\GlobalSquadStudentImport;
use App\Imports\GlobalSquadStudentImportPreviewer;
use App\Imports\StudentImport;
use App\Imports\StudentImportPreviewer;
use App\Models\User;
use Illuminate\Support\Str;

enum ImportKind: string
{
    case Student = 'student';
    case Employee = 'employee';
    case GlobalSquadStudent = 'global-squad-student';

    public function label(): string
    {
        return match ($this) {
            self::Student => 'siswa',
            self::Employee => 'Official',
            self::GlobalSquadStudent => 'siswa ke Tim',
        };
    }

    public function previewer(): AbstractImportPreviewer
    {
        return match ($this) {
            self::Student => app(StudentImportPreviewer::class),
            self::Employee => app(EmployeeImportPreviewer::class),
            self::GlobalSquadStudent => app(GlobalSquadStudentImportPreviewer::class),
        };
    }

    public function importer(User $actor): ImportsPreparedRows
    {
        return match ($this) {
            self::Student => new StudentImport($actor),
            self::Employee => new EmployeeImport($actor),
            self::GlobalSquadStudent => new GlobalSquadStudentImport($actor),
        };
    }

    /**
     * Nama kolom pada sheet template, tanpa tanda bintang wajib diisi.
     *
     * @return array<int, string>
     */
    public function templateKeys(): array
    {
        $headings = match ($this) {
            self::Student => (new StudentImportTemplateSheet)->headings(),
            self::Employee => (new EmployeeImportTemplateSheet)->headings(),
            self::GlobalSquadStudent => (new GlobalSquadStudentImportTemplateSheet)->headings(),
        };

        return array_map(fn (string $heading): string => (string) Str::of($heading)->before(' *')->trim(), $headings);
    }
}
