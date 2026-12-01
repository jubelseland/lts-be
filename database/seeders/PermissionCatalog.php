<?php

namespace Database\Seeders;

final class PermissionCatalog
{
    /** @var list<string> */
    private const CONTENT_MANAGEMENT_MODULES = ['announcement', 'home_banner', 'gallery', 'notification'];

    /** @var array<string, list<string>> */
    private const GROUPS = [
        'dashboard' => ['dashboard.view'],
        'tenant' => [
            'tenant.profile.view', 'tenant.profile.update', 'tenant.settings.view',
            'tenant.settings.update', 'tenant.attendance_settings.view', 'tenant.attendance_settings.update',
        ],
        'user' => ['user.view', 'user.create', 'user.update', 'user.delete', 'user.activate', 'user.deactivate', 'user.reset_password', 'user.assign_role'],
        'role' => ['role.view', 'role.create', 'role.update', 'role.delete', 'role.assign_permission'],
        'employee' => ['employee.view', 'employee.create', 'employee.update', 'employee.activate', 'employee.deactivate'],
        'coach' => ['coach.view', 'coach.create', 'coach.update', 'coach.activate', 'coach.deactivate'],
        'student' => [
            'student.view', 'student.create', 'student.update', 'student.registration.review',
            'student.registration.accept', 'student.registration.reject',
            'student.activate', 'student.set_inactive', 'student.set_alumni',
            'student.guardian.manage', 'student.document.manage',
        ],
        'age_class' => ['age_class.view', 'age_class.create', 'age_class.update', 'age_class.delete'],
        'squad' => [
            'squad.view', 'squad.create', 'squad.update', 'squad.delete', 'squad.student.assign',
            'squad.student.end_membership', 'squad.coach.assign',
            'squad.coach.end_assignment', 'squad.progression.manage',
        ],
        'training_period' => [
            'training_period.view', 'training_period.create', 'training_period.update',
            'training_period.activate', 'training_period.deactivate',
        ],
        'promotion' => ['promotion.view', 'promotion.preview', 'promotion.override_destination', 'promotion.execute'],
        'schedule' => ['schedule.view', 'schedule.create', 'schedule.update', 'schedule.delete'],
        'session' => [
            'session.view', 'session.create', 'session.update', 'session.reschedule',
            'session.change_coach', 'session.cancel', 'session.complete', 'session.attendance.open',
            'session.attendance.view', 'session.attendance.close',
        ],
        'calendar' => ['calendar.view', 'calendar.create', 'calendar.update', 'calendar.delete'],
        'student_attendance' => ['student_attendance.view', 'student_attendance.create', 'student_attendance.update', 'student_attendance.override'],
        'employee_attendance' => ['employee_attendance.view', 'employee_attendance.override'],
        'coach_attendance' => ['coach_attendance.view', 'coach_attendance.override'],
        'student_leave' => ['student_leave.view', 'student_leave.review', 'student_leave.admin_approve', 'student_leave.admin_reject'],
        'employee_leave' => ['employee_leave.view', 'employee_leave.create', 'employee_leave.approve', 'employee_leave.reject'],
        'report' => ['report.view', 'report.create', 'report.update', 'report.delete'],
        'achievement_type' => ['achievement_type.view', 'achievement_type.manage'],
        'achievement' => ['achievement.view', 'achievement.create', 'achievement.update', 'achievement.delete'],
        'tournament' => [
            'tournament.view', 'tournament.create', 'tournament.update', 'tournament.delete',
            'tournament.team.manage', 'tournament.roster.manage', 'tournament.match.view', 'tournament.match.manage',
        ],
        'injury' => ['injury.view', 'injury.update'],
        'health_partner' => ['health_partner.view', 'health_partner.manage'],
        'referral' => ['referral.view', 'referral.create', 'referral.update', 'referral.complete'],
        'bill_type' => ['bill_type.view', 'bill_type.manage'],
        'billing_rule' => ['billing_rule.view', 'billing_rule.manage'],
        'fee_override' => ['fee_override.view', 'fee_override.manage'],
        'finance_bill' => ['finance_bill.view', 'finance_bill.create', 'finance_bill.update', 'finance_bill.cancel'],
        'scholarship' => ['scholarship.view', 'scholarship.manage'],
        'finance_payment' => ['finance_payment.view', 'finance_payment.record'],
        'payment_method' => ['payment_method.view', 'payment_method.manage'],
        'marketplace.category' => ['marketplace.category.view', 'marketplace.category.manage'],
        'marketplace.product' => ['marketplace.product.view', 'marketplace.product.manage', 'marketplace.product.stock_update'],
        'marketplace.order' => ['marketplace.order.view', 'marketplace.order.complete'],
        'marketplace.qris' => ['marketplace.qris.view', 'marketplace.qris.manage'],
        'announcement' => ['announcement.view', 'announcement.create', 'announcement.update', 'announcement.delete', 'announcement.publish'],
        'home_banner' => ['home_banner.view', 'home_banner.create', 'home_banner.update', 'home_banner.delete'],
        'gallery' => ['gallery.view', 'gallery.create', 'gallery.update', 'gallery.delete'],
        'notification' => ['notification.view'],
    ];

    /** @var list<string> */
    private const RETIRED_CODES = [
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

    /** @return list<array{code: string, module: string, action: string, description: null}> */
    public static function all(): array
    {
        $permissions = [];

        foreach (self::GROUPS as $codes) {
            foreach ($codes as $code) {
                [$module, $action] = explode('.', $code, 2);
                $permissions[] = [
                    'code' => $code,
                    'module' => $module,
                    'action' => $action,
                    'description' => null,
                ];
            }
        }

        return $permissions;
    }

    /** @return list<string> */
    public static function retired(): array
    {
        return self::RETIRED_CODES;
    }

    /** @return list<string> */
    public static function coachBaseline(): array
    {
        return [
            'dashboard.view', 'age_class.view', 'student.view', 'squad.view', 'schedule.view', 'session.view', 'session.update',
            'session.complete', 'session.attendance.open', 'session.attendance.view',
            'session.attendance.close', 'training_period.view', 'calendar.view', 'student_attendance.view',
            'student_attendance.create', 'student_attendance.update', 'student_attendance.override', 'student_leave.view', 'student_leave.review',
            'report.view', 'achievement_type.view', 'achievement.view', 'tournament.view', 'tournament.match.view',
            'injury.view', 'injury.update',
        ];
    }

    /** @return list<string> */
    public static function coachDashboardModules(): array
    {
        $modules = [];

        foreach (self::coachBaseline() as $permissionCode) {
            [$module] = explode('.', $permissionCode, 2);

            if (in_array($module, ['tournament', ...self::CONTENT_MANAGEMENT_MODULES], true)) {
                continue;
            }

            $modules[] = $module;
        }

        return array_values(array_unique($modules));
    }
}
