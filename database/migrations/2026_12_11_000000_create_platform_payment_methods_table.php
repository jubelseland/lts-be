<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Create the platform-wide payment method list and make every existing SSB follow it.
     */
    public function up(): void
    {
        Schema::create('platform_payment_methods', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 50)->unique();
            $table->string('name', 100);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $methods = [
            ['code' => 'cash', 'name' => 'Tunai', 'sort_order' => 1],
            ['code' => 'transfer', 'name' => 'Transfer Bank', 'sort_order' => 2],
            ['code' => 'qris', 'name' => 'QRIS', 'sort_order' => 3],
            ['code' => 'va', 'name' => 'Virtual Account', 'sort_order' => 4],
            ['code' => 'credit_card', 'name' => 'Kartu Kredit', 'sort_order' => 5],
        ];
        $now = now();

        DB::table('platform_payment_methods')->insert(array_map(
            static fn (array $method): array => [...$method, 'id' => (string) Str::uuid(), 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            $methods,
        ));

        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            foreach ($methods as $method) {
                $existing = DB::table('payment_methods')->where('tenant_id', $tenantId)->where('code', $method['code']);

                if ($existing->exists()) {
                    $existing->update(['name' => $method['name'], 'sort_order' => $method['sort_order'], 'is_active' => true, 'updated_at' => $now]);

                    continue;
                }

                DB::table('payment_methods')->insert([
                    ...$method,
                    'id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        DB::table('payment_methods')
            ->whereNotIn('code', array_column($methods, 'code'))
            ->update(['is_active' => false, 'updated_at' => $now]);
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_payment_methods');
    }
};
