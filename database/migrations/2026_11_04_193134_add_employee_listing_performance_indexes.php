<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->index(['tenant_id', 'created_at', 'id'], 'employees_tenant_listing_index');
            $table->index(['tenant_id', 'is_active'], 'employees_tenant_active_index');
        });

        Schema::table('employee_leave_requests', function (Blueprint $table): void {
            $table->index('employee_id', 'employee_leave_employee_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('employee_leave_requests', function (Blueprint $table): void {
            $table->dropIndex('employee_leave_employee_index');
        });

        Schema::table('employees', function (Blueprint $table): void {
            $table->dropIndex('employees_tenant_active_index');
            $table->dropIndex('employees_tenant_listing_index');
        });
    }
};
