<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('finance_payment_attempts', function (Blueprint $table): void {
            $table->foreignUuid('payment_method_id')
                ->nullable()
                ->after('finance_bill_id')
                ->constrained('payment_methods')
                ->restrictOnDelete();
        });

        $defaultMethods = [
            ['code' => 'cash', 'name' => 'Tunai', 'sort_order' => 1],
            ['code' => 'transfer', 'name' => 'Transfer Bank', 'sort_order' => 2],
            ['code' => 'qris', 'name' => 'QRIS', 'sort_order' => 3],
            ['code' => 'va', 'name' => 'Virtual Account', 'sort_order' => 4],
            ['code' => 'credit_card', 'name' => 'Kartu Kredit', 'sort_order' => 5],
        ];

        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            foreach ($defaultMethods as $method) {
                DB::table('payment_methods')->insertOrIgnore([
                    'id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'code' => $method['code'],
                    'name' => $method['name'],
                    'sort_order' => $method['sort_order'],
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        DB::table('finance_payment_attempts')
            ->select(['id', 'tenant_id', 'channel'])
            ->orderBy('id')
            ->get()
            ->each(function (object $attempt): void {
                $code = filled($attempt->channel)
                    ? Str::of((string) $attempt->channel)->trim()->lower()->replace(' ', '_')->toString()
                    : 'cash';
                $method = DB::table('payment_methods')
                    ->where('tenant_id', $attempt->tenant_id)
                    ->where('code', $code)
                    ->first();

                if ($method === null) {
                    $methodId = (string) Str::uuid();
                    DB::table('payment_methods')->insert([
                        'id' => $methodId,
                        'tenant_id' => $attempt->tenant_id,
                        'code' => $code,
                        'name' => Str::of($code)->replace('_', ' ')->title()->toString(),
                        'sort_order' => 99,
                        'is_active' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } else {
                    $methodId = $method->id;
                }

                DB::table('finance_payment_attempts')
                    ->where('id', $attempt->id)
                    ->update(['payment_method_id' => $methodId]);
            });

        Schema::table('finance_payment_attempts', function (Blueprint $table): void {
            $table->uuid('payment_method_id')->nullable(false)->change();
        });

        Schema::table('finance_payment_attempts', function (Blueprint $table): void {
            $table->dropColumn('channel');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('finance_payment_attempts', function (Blueprint $table): void {
            $table->string('channel', 50)->nullable()->after('provider');
        });

        DB::table('finance_payment_attempts')
            ->join('payment_methods', 'payment_methods.id', '=', 'finance_payment_attempts.payment_method_id')
            ->update(['finance_payment_attempts.channel' => DB::raw('payment_methods.code')]);

        Schema::table('finance_payment_attempts', function (Blueprint $table): void {
            $table->dropForeign(['payment_method_id']);
            $table->dropColumn('payment_method_id');
        });
    }
};
