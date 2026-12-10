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
        foreach ($this->phoneOwnerTables() as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                $table->foreignUuid('canonical_identity_id')
                    ->nullable()
                    ->constrained('canonical_identities')
                    ->restrictOnDelete();
                $table->index('canonical_identity_id', $tableName . '_canonical_identity_id_index');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('identity_phones')->exists() || DB::table('canonical_identities')->exists()) {
            throw new RuntimeException('Phone registry rollback is blocked while registry identities or claims exist.');
        }

        foreach ($this->phoneOwnerTables() as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                $table->dropForeign(['canonical_identity_id']);
                $table->dropIndex($tableName . '_canonical_identity_id_index');
                $table->dropColumn('canonical_identity_id');
            });
        }
    }

    /** @return list<string> */
    private function phoneOwnerTables(): array
    {
        return ['tenants', 'students', 'employees', 'student_guardians', 'health_partners'];
    }
};
