<?php

use App\Enums\MarketplaceCategoryType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketplace_categories', function (Blueprint $table): void {
            $table->string('code', 50)->nullable();
            $table->string('icon', 100)->nullable();
        });

        $sortOrders = [];

        DB::table('marketplace_categories')
            ->select(['id', 'tenant_id', 'name'])
            ->orderBy('tenant_id')
            ->orderBy('created_at')
            ->orderBy('id')
            ->each(function (object $category) use (&$sortOrders): void {
                $name = is_string($category->name) ? json_decode($category->name, true) : null;
                $nameId = is_array($name) ? ($name['id'] ?? null) : null;
                $type = MarketplaceCategoryType::fromLegacyName(is_string($nameId) ? $nameId : null) ?? MarketplaceCategoryType::Merchandise;
                $sortOrders[$category->tenant_id] = ($sortOrders[$category->tenant_id] ?? 0) + 1;

                DB::table('marketplace_categories')
                    ->where('id', $category->id)
                    ->update([
                        'code' => $type->value,
                        'icon' => $type->icon(),
                        'name' => json_encode($type->name(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                        'sort_order' => $sortOrders[$category->tenant_id],
                    ]);
            });

        Schema::table('marketplace_categories', function (Blueprint $table): void {
            $table->string('code', 50)->nullable(false)->change();
            $table->string('icon', 100)->nullable(false)->change();
            $table->unique(['tenant_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::table('marketplace_categories', function (Blueprint $table): void {
            $table->dropUnique('marketplace_categories_tenant_id_code_unique');
            $table->dropColumn(['code', 'icon']);
        });
    }
};
