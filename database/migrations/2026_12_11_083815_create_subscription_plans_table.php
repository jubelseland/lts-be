<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Create the SaaS plans and seed Basic, Medium and Full. They stay hidden from signup until the
     * platform gives them a price.
     */
    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 80)->unique();
            $table->text('description')->nullable();
            $table->unsignedBigInteger('monthly_price')->default(0);
            $table->unsignedBigInteger('yearly_price')->default(0);
            $table->unsignedSmallInteger('trial_days')->default(0);
            $table->json('features');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_public')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        $basic = ['students', 'personnel', 'training', 'student_billing', 'competition', 'announcement'];
        $medium = [...$basic, 'personnel_attendance', 'achievement', 'advanced_finance', 'public_content'];
        $full = [...$medium, 'marketplace', 'tournament', 'health'];
        $now = now();

        foreach (['Basic' => $basic, 'Medium' => $medium, 'Full' => $full] as $name => $features) {
            DB::table('subscription_plans')->insert([
                'id' => (string) Str::uuid(),
                'name' => $name,
                'features' => json_encode($features),
                'sort_order' => match ($name) {
                    'Basic' => 1,
                    'Medium' => 2,
                    default => 3,
                },
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_plans');
    }
};
