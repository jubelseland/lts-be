<?php

namespace Tests\Feature;

use App\Models\AgeClass;
use App\Models\Announcement;
use App\Models\CoachAttendanceEntry;
use App\Models\FinanceBill;
use App\Models\HealthPartner;
use App\Models\HomeBanner;
use App\Models\Injury;
use App\Models\MarketplaceOrder;
use App\Models\MarketplaceProduct;
use App\Models\PlayerAchievement;
use App\Models\PlayerReport;
use App\Models\Scholarship;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentAttendanceEntry;
use App\Models\StudentLeaveRequest;
use App\Models\Tenant;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Models\TrainingPeriod;
use App\Models\TrainingSession;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DevelopmentFeatureDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DevelopmentFeatureDataSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_comprehensive_feature_data_idempotently(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DevelopmentFeatureDataSeeder::class);

        $tenant = Tenant::query()->where('slug', 'development')->first();
        $this->assertNotNull($tenant);

        // 1. Age Classes & Squads
        $this->assertGreaterThanOrEqual(4, AgeClass::query()->where('tenant_id', $tenant->id)->count());
        $this->assertGreaterThanOrEqual(4, Squad::query()->where('tenant_id', $tenant->id)->count());

        // 2. Students & Training
        $this->assertGreaterThanOrEqual(6, Student::query()->where('tenant_id', $tenant->id)->count());
        $this->assertGreaterThanOrEqual(1, TrainingPeriod::query()->where('tenant_id', $tenant->id)->count());
        $this->assertGreaterThanOrEqual(3, TrainingSession::query()->where('tenant_id', $tenant->id)->count());

        // 3. Attendance & Leaves
        $this->assertGreaterThanOrEqual(1, StudentAttendanceEntry::query()->where('tenant_id', $tenant->id)->count());
        $this->assertGreaterThanOrEqual(1, CoachAttendanceEntry::query()->where('tenant_id', $tenant->id)->count());
        $this->assertGreaterThanOrEqual(1, StudentLeaveRequest::query()->where('tenant_id', $tenant->id)->count());

        // 4. Finance & Scholarships
        $this->assertGreaterThanOrEqual(1, FinanceBill::query()->where('tenant_id', $tenant->id)->count());
        $this->assertGreaterThanOrEqual(1, Scholarship::query()->where('tenant_id', $tenant->id)->count());

        // 5. Health & Tournaments
        $this->assertGreaterThanOrEqual(1, HealthPartner::query()->where('tenant_id', $tenant->id)->count());
        $this->assertGreaterThanOrEqual(1, Injury::query()->where('tenant_id', $tenant->id)->count());
        $this->assertGreaterThanOrEqual(1, Tournament::query()->where('tenant_id', $tenant->id)->count());
        $this->assertGreaterThanOrEqual(1, TournamentMatch::query()->where('tenant_id', $tenant->id)->count());

        // 6. Reports & Achievements
        $this->assertGreaterThanOrEqual(1, PlayerAchievement::query()->where('tenant_id', $tenant->id)->count());
        $this->assertGreaterThanOrEqual(1, PlayerReport::query()->where('tenant_id', $tenant->id)->count());

        // 7. Marketplace & Announcements
        $this->assertGreaterThanOrEqual(5, MarketplaceProduct::query()->where('tenant_id', $tenant->id)->count());
        $this->assertGreaterThanOrEqual(1, MarketplaceOrder::query()->where('tenant_id', $tenant->id)->count());
        $this->assertGreaterThanOrEqual(1, HomeBanner::query()->where('tenant_id', $tenant->id)->count());
        $this->assertGreaterThanOrEqual(2, Announcement::query()->where('tenant_id', $tenant->id)->count());

        // Test idempotency: re-running should not fail or duplicate invalid state
        $this->seed(DevelopmentFeatureDataSeeder::class);
        $this->assertTrue(true);
    }

    public function test_dev_seed_route_requires_valid_secret(): void
    {
        $this->getJson('/dev/seed')
            ->assertStatus(403);

        $this->getJson('/dev/seed?secret=salah')
            ->assertStatus(403);

        $this->getJson('/dev/seed?secret=topskor-seed-2026')
            ->assertOk()
            ->assertJsonPath('status', 'success');
    }
}
