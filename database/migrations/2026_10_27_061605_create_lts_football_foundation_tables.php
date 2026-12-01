<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('clubs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->unique()->constrained('tenants')->nullOnDelete();
            $table->string('name', 180);
            $table->string('slug', 180)->unique();
            $table->string('short_name', 80)->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone', 40)->nullable();
            $table->string('address_line', 1000)->nullable();
            $table->char('province_code', 2)->nullable();
            $table->char('regency_code', 5)->nullable();
            $table->char('district_code', 8)->nullable();
            $table->string('village_code', 13)->nullable();
            $table->char('postal_code', 5)->nullable();
            $table->foreignUuid('lts_zone_id')->nullable()->constrained('lts_zones')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['is_active', 'name']);
            $table->index('regency_code');
            $table->index('lts_zone_id');
        });

        Schema::create('club_officials', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('club_id')->constrained('clubs')->restrictOnDelete();
            $table->string('name', 150);
            $table->string('position', 120);
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->date('started_at')->nullable();
            $table->date('ended_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['club_id', 'ended_at']);
        });

        Schema::create('players', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('student_id')->nullable()->unique()->constrained('students')->nullOnDelete();
            $table->string('name', 180);
            $table->date('date_of_birth');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['is_active', 'name']);
            $table->index('date_of_birth');
        });

        Schema::create('player_club_memberships', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('player_id')->constrained('players')->restrictOnDelete();
            $table->foreignUuid('club_id')->constrained('clubs')->restrictOnDelete();
            $table->date('started_at');
            $table->date('ended_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['player_id', 'started_at']);
            $table->index(['club_id', 'started_at']);
            $table->index('ended_at');
        });

        $driver = DB::connection()->getDriverName();

        if (! in_array($driver, ['pgsql', 'sqlite'], true)) {
            throw new RuntimeException("The LTS membership invariant requires a PostgreSQL or SQLite partial-index capable database; [{$driver}] is unsupported.");
        }

        DB::statement('CREATE UNIQUE INDEX player_club_memberships_one_open_per_player ON player_club_memberships (player_id) WHERE ended_at IS NULL');

        Schema::create('competitions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 200);
            $table->string('slug', 200)->unique();
            $table->string('type', 30);
            $table->string('status', 30)->default('draft');
            $table->string('season_label', 80)->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->foreignUuid('lts_region_id')->nullable()->constrained('lts_regions')->restrictOnDelete();
            $table->foreignUuid('lts_zone_id')->nullable()->constrained('lts_zones')->restrictOnDelete();
            $table->text('description')->nullable();
            $table->timestamps();
            $table->index(['status', 'type']);
            $table->index(['lts_region_id', 'lts_zone_id']);
        });

        Schema::create('competition_categories', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('competition_id')->constrained('competitions')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('code', 80)->nullable();
            $table->string('slug', 120);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['competition_id', 'slug']);
            $table->index(['competition_id', 'sort_order']);
            $table->index(['competition_id', 'is_active']);
        });

        Schema::create('venues', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 180);
            $table->string('address_line', 1000)->nullable();
            $table->char('province_code', 2)->nullable();
            $table->char('regency_code', 5)->nullable();
            $table->char('district_code', 8)->nullable();
            $table->string('village_code', 13)->nullable();
            $table->char('postal_code', 5)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['is_active', 'name']);
            $table->index('regency_code');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('venues');
        Schema::dropIfExists('competition_categories');
        Schema::dropIfExists('competitions');
        Schema::dropIfExists('player_club_memberships');
        Schema::dropIfExists('players');
        Schema::dropIfExists('club_officials');
        Schema::dropIfExists('clubs');
    }
};
