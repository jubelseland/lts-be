<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_fee_policies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('purpose', 30);
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants')->cascadeOnDelete();
            $table->string('platform_fee_mode', 12)->default('fixed');
            $table->unsignedBigInteger('platform_fee_fixed_amount')->default(0);
            $table->unsignedInteger('platform_fee_basis_points')->default(0);
            $table->unsignedInteger('estimated_mdr_basis_points')->default(70);
            $table->unsignedInteger('payer_share_basis_points')->default(10000);
            $table->unsignedInteger('version')->default(1);
            $table->foreignUuid('updated_by_platform_user_id')->nullable()->constrained('platform_users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['purpose', 'tenant_id']);
        });

        DB::statement('CREATE UNIQUE INDEX payment_fee_policies_one_global_per_purpose ON payment_fee_policies (purpose) WHERE tenant_id IS NULL');

        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE payment_fee_policies ADD CONSTRAINT payment_fee_policies_purpose_check CHECK (purpose IN ('student_bill', 'competition'))");
            DB::statement("ALTER TABLE payment_fee_policies ADD CONSTRAINT payment_fee_policies_mode_check CHECK (platform_fee_mode IN ('fixed', 'percentage'))");
            DB::statement('ALTER TABLE payment_fee_policies ADD CONSTRAINT payment_fee_policies_fee_percentage_check CHECK (platform_fee_basis_points BETWEEN 0 AND 10000)');
            DB::statement('ALTER TABLE payment_fee_policies ADD CONSTRAINT payment_fee_policies_mdr_check CHECK (estimated_mdr_basis_points BETWEEN 0 AND 9999)');
            DB::statement('ALTER TABLE payment_fee_policies ADD CONSTRAINT payment_fee_policies_payer_share_check CHECK (payer_share_basis_points BETWEEN 0 AND 10000)');
            DB::statement("ALTER TABLE payment_fee_policies ADD CONSTRAINT payment_fee_policies_competition_global_check CHECK (purpose <> 'competition' OR tenant_id IS NULL)");
        }

        Schema::create('payment_fee_policy_histories', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('payment_fee_policy_id')->constrained('payment_fee_policies')->cascadeOnDelete();
            $table->foreignUuid('platform_user_id')->nullable()->constrained('platform_users')->nullOnDelete();
            $table->string('action', 20);
            $table->unsignedInteger('version');
            $table->json('before')->nullable();
            $table->json('after');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['payment_fee_policy_id', 'created_at']);
        });

        $now = now();

        foreach (['student_bill', 'competition'] as $purpose) {
            DB::table('payment_fee_policies')->insert([
                'id' => (string) Str::uuid(),
                'purpose' => $purpose,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_fee_policy_histories');
        Schema::dropIfExists('payment_fee_policies');
    }
};
