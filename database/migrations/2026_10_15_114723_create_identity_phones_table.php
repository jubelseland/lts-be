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
        Schema::create('identity_phones', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('canonical_identity_id')->constrained('canonical_identities')->restrictOnDelete();
            $table->string('phone_e164', 16);
            $table->text('original_input');
            $table->string('region', 2)->nullable();
            $table->enum('claim_status', ['active', 'reserved', 'released'])->default('active');
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
            $table->unique('phone_e164', 'identity_phones_lifetime_phone_unique');
            $table->index(['canonical_identity_id', 'created_at'], 'identity_phones_identity_created_index');
        });

        DB::statement("CREATE UNIQUE INDEX identity_phones_current_primary_unique ON identity_phones (canonical_identity_id) WHERE is_primary = true AND claim_status IN ('active', 'reserved')");

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE identity_phones ADD CONSTRAINT identity_phones_phone_e164_check CHECK (phone_e164 ~ '^\\+[1-9][0-9]{1,14}$')");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('identity_phones') && DB::table('identity_phones')->exists()) {
            throw new RuntimeException('Phone registry rollback is blocked while phone claims exist.');
        }

        Schema::dropIfExists('identity_phones');
    }
};
