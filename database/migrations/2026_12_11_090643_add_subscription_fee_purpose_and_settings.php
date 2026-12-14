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
        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->unsignedSmallInteger('subscription_reminder_days')->default(7);
            $table->unsignedSmallInteger('subscription_grace_days')->default(0);
        });

        $this->allowPurposes(['student_bill', 'competition', 'subscription']);

        $now = now();

        DB::table('payment_fee_policies')->insert([
            'id' => (string) Str::uuid(),
            'purpose' => 'subscription',
            'payer_share_basis_points' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        DB::table('payment_fee_policies')->where('purpose', 'subscription')->delete();

        $this->allowPurposes(['student_bill', 'competition']);

        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->dropColumn(['subscription_reminder_days', 'subscription_grace_days']);
        });
    }

    /** @param list<string> $purposes */
    private function allowPurposes(array $purposes): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        $list = implode(', ', array_map(fn (string $purpose): string => "'{$purpose}'", $purposes));

        DB::statement('ALTER TABLE payment_fee_policies DROP CONSTRAINT IF EXISTS payment_fee_policies_purpose_check');
        DB::statement("ALTER TABLE payment_fee_policies ADD CONSTRAINT payment_fee_policies_purpose_check CHECK (purpose IN ({$list}))");
    }
};
