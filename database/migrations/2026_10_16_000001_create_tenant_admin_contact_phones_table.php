<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_admin_contact_phones', function (Blueprint $table): void {
            $table->uuid('contact_id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('canonical_identity_id')->constrained('canonical_identities')->restrictOnDelete();
            $table->string('phone_e164', 16);
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();
            $table->unique('phone_e164', 'tenant_admin_contact_phone_e164_unique');
            $table->index(['tenant_id', 'removed_at'], 'tenant_admin_contact_phone_owner_index');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('tenant_admin_contact_phones') && DB::table('tenant_admin_contact_phones')->exists()) {
            throw new RuntimeException('Tenant contact phone mapping rollback is blocked while contact mappings exist.');
        }

        Schema::dropIfExists('tenant_admin_contact_phones');
    }
};
