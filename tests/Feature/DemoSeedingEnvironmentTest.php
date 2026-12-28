<?php

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Models\Banner;
use App\Models\Competition;
use App\Models\CompetitionEntry;
use App\Models\EcosystemPartner;
use App\Models\LtsUser;
use App\Models\NewsArticle;
use App\Models\PlatformUser;
use App\Models\Role;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Support\DemoSeedingGuard;
use Database\Seeders\CompetitionDemoSeeder;
use Database\Seeders\CompetitionFormatScenarioSeeder;
use Database\Seeders\CompletedCompetitionScenarioSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\LtsCmsDemoContentSeeder;
use Database\Seeders\LtsDevelopmentAccountSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

const DEMO_LTS_SECRET = 'lts-staging-secret-2027';
const DEMO_SSB_ADMIN_SECRET = 'ssb-staging-secret-2027';

function useEnvironment(string $environment, bool $optIn = false, bool $withSecrets = true): void
{
    app()['env'] = $environment;

    config([
        'demo.seed_enabled' => $optIn,
        'demo.lts_password' => $withSecrets ? DEMO_LTS_SECRET : null,
        'demo.ssb_admin_password' => $withSecrets ? DEMO_SSB_ADMIN_SECRET : null,
    ]);
}

/**
 * @param  class-string<Seeder>  $seeder
 */
function runSeeder(string $seeder): void
{
    app($seeder)->setContainer(app())->__invoke();
}

/**
 * @return array<string, int>
 */
function demoSeedCounts(): array
{
    return [
        'lts_users' => LtsUser::query()->count(),
        'tenants' => Tenant::query()->count(),
        'users' => User::query()->count(),
        'students' => Student::query()->count(),
        'articles' => NewsArticle::query()->count(),
        'banners' => Banner::query()->count(),
        'partners' => EcosystemPartner::query()->count(),
        'competitions' => Competition::query()->count(),
        'entries' => CompetitionEntry::query()->count(),
    ];
}

dataset('demo seeders', [
    'LTS development account' => [LtsDevelopmentAccountSeeder::class],
    'LTS CMS demo content' => [LtsCmsDemoContentSeeder::class],
    'competition demo' => [CompetitionDemoSeeder::class],
    'competition scenarios' => [CompetitionFormatScenarioSeeder::class],
    'finished competition scenarios' => [CompletedCompetitionScenarioSeeder::class],
]);

test('staging with the opt-in seeds the complete demo data with secret passwords and stays idempotent', function (): void {
    useEnvironment('staging', optIn: true);

    runSeeder(DatabaseSeeder::class);

    $lts = LtsUser::query()->where('email', 'lts@gmail.com')->firstOrFail();
    $readyToRun = Competition::query()->where('slug', 'like', 'skenario-%')->get();
    $finished = Competition::query()->where('slug', 'like', 'contoh-selesai-%')->get();
    $ssbAdmins = User::query()->where('email', 'like', 'admin@%.test')->get();

    expect(LtsUser::query()->count())->toBe(1)
        ->and(Hash::check(DEMO_LTS_SECRET, $lts->password))->toBeTrue()
        ->and(Hash::check('password', $lts->password))->toBeFalse()
        ->and(Tenant::query()->count())->toBe(12)
        ->and(Student::query()->where('registration_status', 'accepted')->where('player_status', 'active')->count())->toBe(288)
        ->and(NewsArticle::query()->count())->toBe(7)
        ->and(Banner::query()->count())->toBe(3)
        ->and(EcosystemPartner::query()->count())->toBe(4)
        ->and(Competition::query()->count())->toBe(8)
        ->and($readyToRun->map(fn (Competition $competition): CompetitionStatus => $competition->status)->unique()->all())->toBe([CompetitionStatus::Registration])
        ->and($finished->map(fn (Competition $competition): CompetitionStatus => $competition->status)->unique()->all())->toBe([CompetitionStatus::Completed])
        ->and($readyToRun->where('type', CompetitionType::League))->toHaveCount(2)
        ->and($readyToRun->where('type', CompetitionType::Tournament))->toHaveCount(2)
        ->and(CompetitionEntry::query()->whereHas('category', fn (Builder $query) => $query->whereIn('competition_id', $readyToRun->modelKeys()))->where('status', CompetitionEntryStatus::Approved)->count())->toBe(68)
        ->and(PlatformUser::query()->count())->toBe(0)
        ->and($ssbAdmins)->toHaveCount(12)
        ->and($ssbAdmins->every(fn (User $user): bool => Hash::check(DEMO_SSB_ADMIN_SECRET, $user->password)))->toBeTrue()
        ->and($ssbAdmins->contains(fn (User $user): bool => Hash::check('password', $user->password)))->toBeFalse()
        ->and(User::query()->where('email', 'demo@gmail.com')->exists())->toBeFalse()
        ->and(Role::query()->where('code', 'siswa')->distinct()->count('tenant_id'))->toBe(12)
        ->and(Role::query()->where('code', 'pelatih')->distinct()->count('tenant_id'))->toBe(12);

    $first = demoSeedCounts();

    runSeeder(DatabaseSeeder::class);

    expect(demoSeedCounts())->toBe($first);
});

test('staging without the opt-in seeds no demo data and refuses every demo seeder', function (string $seeder): void {
    useEnvironment('staging', optIn: false);

    runSeeder(DatabaseSeeder::class);

    expect(LtsUser::query()->count())->toBe(0)
        ->and(Tenant::query()->where('slug', 'development')->exists())->toBeFalse()
        ->and(User::query()->count())->toBe(0)
        ->and(fn () => runSeeder($seeder))->toThrow(RuntimeException::class);
})->with('demo seeders');

test('staging with the opt-in refuses to seed without strong secrets and writes nothing', function (): void {
    useEnvironment('staging', optIn: true, withSecrets: false);

    expect(fn () => runSeeder(DatabaseSeeder::class))->toThrow(RuntimeException::class, 'SEED_DEMO_LTS_PASSWORD');
    expect(LtsUser::query()->count())->toBe(0)
        ->and(Tenant::query()->count())->toBe(0);

    config(['demo.lts_password' => 'password', 'demo.ssb_admin_password' => DEMO_SSB_ADMIN_SECRET]);
    expect(fn () => runSeeder(DatabaseSeeder::class))->toThrow(RuntimeException::class, 'SEED_DEMO_LTS_PASSWORD');

    config(['demo.lts_password' => DEMO_LTS_SECRET, 'demo.ssb_admin_password' => 'short']);
    expect(fn () => runSeeder(DatabaseSeeder::class))->toThrow(RuntimeException::class, 'SEED_DEMO_SSB_ADMIN_PASSWORD');
});

test('the secret value is never part of the failure message', function (): void {
    useEnvironment('staging', optIn: true);
    config(['demo.lts_password' => 'weak-pass']);

    try {
        DemoSeedingGuard::assertCredentialsConfigured();
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->not->toContain('weak-pass');

        return;
    }

    $this->fail('A weak staging secret must be rejected.');
});

test('production always refuses demo seeding even with the opt-in enabled', function (string $seeder): void {
    useEnvironment('production', optIn: true);

    runSeeder(DatabaseSeeder::class);

    expect(LtsUser::query()->count())->toBe(0)
        ->and(Tenant::query()->where('slug', 'development')->exists())->toBeFalse()
        ->and(User::query()->count())->toBe(0)
        ->and(DemoSeedingGuard::isAllowed())->toBeFalse()
        ->and(fn () => runSeeder($seeder))->toThrow(RuntimeException::class);
})->with('demo seeders');

test('the opt-in only applies to the staging environment', function (string $environment): void {
    useEnvironment($environment, optIn: true);

    expect(DemoSeedingGuard::isAllowed(['local']))->toBeFalse()
        ->and(fn () => runSeeder(LtsDevelopmentAccountSeeder::class))->toThrow(RuntimeException::class);
})->with(['prod', 'development', 'qa']);

test('local and testing keep their existing demo behaviour with the default password', function (): void {
    useEnvironment('testing');
    config(['demo.lts_password' => null]);

    runSeeder(LtsDevelopmentAccountSeeder::class);

    expect(Hash::check('password', LtsUser::query()->where('email', 'lts@gmail.com')->firstOrFail()->password))->toBeTrue()
        ->and(DemoSeedingGuard::isAllowed())->toBeTrue()
        ->and(DemoSeedingGuard::isAllowed(['local']))->toBeFalse()
        ->and(fn () => runSeeder(CompetitionDemoSeeder::class))->toThrow(RuntimeException::class);

    useEnvironment('local', withSecrets: false);

    expect(DemoSeedingGuard::isAllowed(['local']))->toBeTrue()
        ->and(DemoSeedingGuard::password('ssb_admin_password'))->toBe('password');
});

test('the competition demo seeder needs the LTS account to exist first', function (): void {
    useEnvironment('staging', optIn: true);

    expect(fn () => runSeeder(CompetitionDemoSeeder::class))
        ->toThrow(RuntimeException::class, 'LTS development account seeder');
});

test('the main seeder never runs the credential backfill that resets student passwords', function (): void {
    expect(file_get_contents(database_path('seeders/DatabaseSeeder.php')))
        ->not->toContain('BackfillStudentAccountCredentialsSeeder');
});
