<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A plan carries its own list of billing cycles instead of one monthly and one yearly price.
     * The old prices become the 1 and 12 month cycles, and every month count already chosen keeps a price.
     */
    public function up(): void
    {
        Schema::table('subscription_plans', function (Blueprint $table): void {
            $table->json('cycles')->nullable();
        });

        DB::table('tenant_applications')->where('billing_cycle', 'yearly')->update(['month_count' => 12]);
        DB::table('tenant_applications')->where('billing_cycle', 'monthly')->whereNull('month_count')->update(['month_count' => 1]);

        foreach (DB::table('subscription_plans')->get(['id', 'monthly_price', 'yearly_price']) as $plan) {
            DB::table('subscription_plans')->where('id', $plan->id)->update(['cycles' => json_encode($this->cyclesFor($plan))]);
        }

        Schema::table('subscription_plans', function (Blueprint $table): void {
            $table->dropColumn(['monthly_price', 'yearly_price']);
        });
        Schema::table('tenant_subscriptions', function (Blueprint $table): void {
            $table->dropColumn(['billing_cycle', 'next_billing_cycle']);
        });
        Schema::table('tenant_applications', function (Blueprint $table): void {
            $table->dropColumn('billing_cycle');
        });
        Schema::table('subscription_invoices', function (Blueprint $table): void {
            $table->dropColumn('billing_cycle');
        });
    }

    public function down(): void
    {
        Schema::table('subscription_plans', function (Blueprint $table): void {
            $table->unsignedBigInteger('monthly_price')->default(0);
            $table->unsignedBigInteger('yearly_price')->default(0);
        });

        foreach (DB::table('subscription_plans')->get(['id', 'cycles']) as $plan) {
            $prices = array_column(json_decode($plan->cycles ?? '[]', true), 'price', 'months');
            DB::table('subscription_plans')->where('id', $plan->id)->update([
                'monthly_price' => $prices[1] ?? 0,
                'yearly_price' => $prices[12] ?? 0,
            ]);
        }

        Schema::table('subscription_plans', function (Blueprint $table): void {
            $table->dropColumn('cycles');
        });
        Schema::table('tenant_subscriptions', function (Blueprint $table): void {
            $table->string('billing_cycle', 10)->default('monthly');
            $table->string('next_billing_cycle', 10)->nullable();
        });
        Schema::table('tenant_applications', function (Blueprint $table): void {
            $table->string('billing_cycle', 16)->nullable();
        });
        Schema::table('subscription_invoices', function (Blueprint $table): void {
            $table->string('billing_cycle', 10)->default('monthly');
        });

        foreach (['tenant_subscriptions', 'tenant_applications', 'subscription_invoices'] as $table) {
            DB::table($table)->where('month_count', 12)->update(['billing_cycle' => 'yearly']);
        }
        DB::table('tenant_applications')->whereNotNull('month_count')->whereNull('billing_cycle')->update(['billing_cycle' => 'monthly']);
        DB::table('tenant_subscriptions')->where('next_month_count', 12)->update(['next_billing_cycle' => 'yearly']);
        DB::table('tenant_subscriptions')->whereNotNull('next_month_count')->whereNull('next_billing_cycle')->update(['next_billing_cycle' => 'monthly']);
    }

    /** @return list<array{months: int, price: int}> */
    private function cyclesFor(object $plan): array
    {
        $prices = array_filter([1 => (int) $plan->monthly_price, 12 => (int) $plan->yearly_price]);
        $inUse = DB::table('tenant_subscriptions')->where('plan_id', $plan->id)->pluck('month_count')
            ->merge(DB::table('tenant_subscriptions')->where('next_plan_id', $plan->id)->pluck('next_month_count'))
            ->merge(DB::table('tenant_applications')->where('subscription_plan_id', $plan->id)->pluck('month_count'));

        foreach ($inUse->filter()->unique() as $months) {
            if (! isset($prices[$months]) && $plan->monthly_price > 0) {
                $prices[(int) $months] = (int) $plan->monthly_price * (int) $months;
            }
        }

        ksort($prices);

        return array_map(fn (int $months, int $price): array => ['months' => $months, 'price' => $price], array_keys($prices), $prices);
    }
};
