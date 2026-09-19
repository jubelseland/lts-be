<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** @var list<string> */
    private const RETIRED_CODES = [
        'announcement.archive',
        'announcement.delete_draft',
        'role.duplicate',
        'student.account.create',
        'squad.student.transfer',
        'session.attendance.override',
        'student_attendance.export',
        'employee_attendance.export',
        'coach_attendance.export',
        'injury.create',
        'injury.close',
        'finance_bill.generate',
        'finance_payment.reconcile',
        'home_banner.reorder',
    ];

    public function up(): void
    {
        DB::table('permissions')
            ->whereIn('code', self::RETIRED_CODES)
            ->delete();

        $notificationPermissionId = DB::table('permissions')
            ->where('code', 'notification.view')
            ->value('id');

        if ($notificationPermissionId !== null) {
            DB::table('role_permissions')
                ->whereIn('role_id', DB::table('roles')->where('code', 'pelatih')->where('is_system', true)->pluck('id'))
                ->where('permission_id', $notificationPermissionId)
                ->delete();
        }
    }

    public function down(): void
    {
        // Retired permission entries are intentionally not restored.
    }
};
