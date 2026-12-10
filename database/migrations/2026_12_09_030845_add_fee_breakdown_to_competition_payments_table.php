<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('competition_payments', function (Blueprint $table): void {
            $table->unsignedBigInteger('payer_fee_amount')->default(0)->after('amount');
            $table->unsignedBigInteger('mdr_amount')->default(0)->after('payer_fee_amount');
            $table->unsignedBigInteger('platform_fee_amount')->default(0)->after('mdr_amount');
            $table->unsignedBigInteger('receiver_net_amount')->nullable()->after('platform_fee_amount');
            $table->unsignedInteger('mdr_basis_points')->nullable()->after('receiver_net_amount');
            $table->unsignedInteger('payer_share_basis_points')->nullable()->after('mdr_basis_points');
            $table->foreignUuid('payment_fee_policy_id')->nullable()->after('payer_share_basis_points')
                ->constrained('payment_fee_policies')->nullOnDelete();
            $table->unsignedInteger('payment_fee_policy_version')->nullable()->after('payment_fee_policy_id');
        });
    }

    public function down(): void
    {
        Schema::table('competition_payments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('payment_fee_policy_id');
            $table->dropColumn([
                'payer_fee_amount',
                'mdr_amount',
                'platform_fee_amount',
                'receiver_net_amount',
                'mdr_basis_points',
                'payer_share_basis_points',
                'payment_fee_policy_version',
            ]);
        });
    }
};
