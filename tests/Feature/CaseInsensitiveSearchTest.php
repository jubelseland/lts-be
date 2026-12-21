<?php

use App\Http\Controllers\LtsTenantImpersonationStartController;
use App\Models\Competition;
use App\Models\CompetitionInvoice;
use App\Models\FinanceBill;
use App\Services\StudentCodeGenerator;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use Illuminate\Database\Query\Processors\PostgresProcessor;
use Illuminate\Support\Facades\File;

/**
 * PostgreSQL treats `like` as case sensitive while the SQLite test database does not,
 * so a case sensitive search never fails in an ordinary feature test.
 */
test('searches use whereLike so they ignore letter case on PostgreSQL', function (): void {
    $lookupsWithKnownCase = collect([
        LtsTenantImpersonationStartController::class,
        CompetitionInvoice::class,
        FinanceBill::class,
        StudentCodeGenerator::class,
    ])->map(fn (string $class): string => (string) realpath((string) (new ReflectionClass($class))->getFileName()));

    $offenders = collect(File::allFiles(app_path()))
        ->filter(fn (SplFileInfo $file): bool => $file->getExtension() === 'php')
        ->reject(fn (SplFileInfo $file): bool => $lookupsWithKnownCase->contains($file->getRealPath()))
        ->filter(fn (SplFileInfo $file): bool => preg_match('/[\'"]like[\'"]\s*,/i', (string) file_get_contents($file->getRealPath())) === 1)
        ->map(fn (SplFileInfo $file): string => $file->getRealPath())
        ->values()
        ->all();

    expect($offenders)->toBe([]);
});

test('whereLike compiles to a case insensitive operator on PostgreSQL, also inside JSON columns', function (): void {
    $connection = new Connection(fn () => null);
    $query = new Builder($connection, new PostgresGrammar($connection), new PostgresProcessor);

    expect($query->from((new Competition)->getTable())->whereLike('name', '%garuda%')->orWhereLike('title->id', '%garuda%')->toSql())
        ->toContain('"name"::text ilike ?')
        ->toContain('"title"->>\'id\'::text ilike ?');
});
