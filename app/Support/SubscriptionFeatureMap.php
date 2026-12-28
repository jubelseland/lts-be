<?php

namespace App\Support;

use App\Enums\SubscriptionFeature;
use App\Filament\App\Pages\AvailableCompetitions;
use App\Filament\App\Pages\BulkSchedules;
use App\Filament\App\Pages\CompetitionTitles;
use App\Filament\App\Pages\ScholarshipStudents;
use App\Filament\App\Pages\Subscription;
use App\Filament\App\Pages\TenantProfile;
use App\Filament\App\Resources\AchievementTypes\AchievementTypeResource;
use App\Filament\App\Resources\AgeClasses\AgeClassResource;
use App\Filament\App\Resources\Announcements\AnnouncementResource;
use App\Filament\App\Resources\BillingRules\BillingRuleResource;
use App\Filament\App\Resources\BillTypes\BillTypeResource;
use App\Filament\App\Resources\CalendarEvents\CalendarEventResource;
use App\Filament\App\Resources\CoachAttendances\CoachAttendanceResource;
use App\Filament\App\Resources\Coaches\CoachResource;
use App\Filament\App\Resources\CompetitionRegistrations\CompetitionRegistrationResource;
use App\Filament\App\Resources\EmployeeAttendances\EmployeeAttendanceResource;
use App\Filament\App\Resources\EmployeeLeaves\EmployeeLeaveResource;
use App\Filament\App\Resources\Employees\EmployeeResource;
use App\Filament\App\Resources\FinanceBills\FinanceBillResource;
use App\Filament\App\Resources\FinancePaymentAttempts\FinancePaymentAttemptResource;
use App\Filament\App\Resources\FinancePayments\FinancePaymentResource;
use App\Filament\App\Resources\Galleries\GalleryResource;
use App\Filament\App\Resources\HealthPartners\HealthPartnerResource;
use App\Filament\App\Resources\HomeBanners\HomeBannerResource;
use App\Filament\App\Resources\Injuries\InjuryResource;
use App\Filament\App\Resources\InjuryReferrals\InjuryReferralResource;
use App\Filament\App\Resources\MarketplaceCategories\MarketplaceCategoryResource;
use App\Filament\App\Resources\MarketplaceOrders\MarketplaceOrderResource;
use App\Filament\App\Resources\MarketplaceProducts\MarketplaceProductResource;
use App\Filament\App\Resources\MarketplaceQris\MarketplaceQrisResource;
use App\Filament\App\Resources\Notifications\NotificationResource;
use App\Filament\App\Resources\PlayerAchievements\PlayerAchievementResource;
use App\Filament\App\Resources\PlayerReports\PlayerReportResource;
use App\Filament\App\Resources\PromotionRuns\PromotionRunResource;
use App\Filament\App\Resources\Roles\RoleResource;
use App\Filament\App\Resources\Schedules\ScheduleResource;
use App\Filament\App\Resources\Scholarships\ScholarshipResource;
use App\Filament\App\Resources\Squads\RelationManagers\CoachAssignmentHistoryRelationManager;
use App\Filament\App\Resources\Squads\RelationManagers\CoachAssignmentsRelationManager;
use App\Filament\App\Resources\Squads\RelationManagers\ProgressionRulesRelationManager;
use App\Filament\App\Resources\Squads\SquadResource;
use App\Filament\App\Resources\Squads\StudentAttendances\StudentAttendanceResource;
use App\Filament\App\Resources\SsbPayoutAccounts\SsbPayoutAccountResource;
use App\Filament\App\Resources\SsbWalletEntries\SsbWalletEntryResource;
use App\Filament\App\Resources\StudentFeeOverrides\StudentFeeOverrideResource;
use App\Filament\App\Resources\StudentLeaves\StudentLeaveResource;
use App\Filament\App\Resources\Students\RelationManagers\StudentScholarshipsRelationManager;
use App\Filament\App\Resources\Students\StudentResource;
use App\Filament\App\Resources\TenantCmsProfiles\TenantCmsProfileResource;
use App\Filament\App\Resources\TournamentMatches\TournamentMatchResource;
use App\Filament\App\Resources\Tournaments\TournamentResource;
use App\Filament\App\Resources\TournamentTeams\TournamentTeamResource;
use App\Filament\App\Resources\TrainingPeriods\TrainingPeriodResource;
use App\Filament\App\Resources\TrainingSessions\TrainingSessionResource;
use App\Filament\App\Resources\Users\UserResource;
use App\Filament\Pages\Dashboard;

/**
 * Which subscription module each SSB screen belongs to. A screen missing from both lists fails the
 * test suite, so a new one cannot be left open by accident.
 */
final class SubscriptionFeatureMap
{
    /** @var array<class-string, SubscriptionFeature> */
    public const array CLASSES = [
        StudentResource::class => SubscriptionFeature::Students,
        AgeClassResource::class => SubscriptionFeature::Students,
        SquadResource::class => SubscriptionFeature::Students,

        EmployeeResource::class => SubscriptionFeature::Personnel,
        CoachResource::class => SubscriptionFeature::Personnel,
        CoachAssignmentsRelationManager::class => SubscriptionFeature::Personnel,
        CoachAssignmentHistoryRelationManager::class => SubscriptionFeature::Personnel,

        ScheduleResource::class => SubscriptionFeature::Training,
        BulkSchedules::class => SubscriptionFeature::Training,
        TrainingSessionResource::class => SubscriptionFeature::Training,
        TrainingPeriodResource::class => SubscriptionFeature::Training,
        CalendarEventResource::class => SubscriptionFeature::Training,
        StudentAttendanceResource::class => SubscriptionFeature::Training,

        BillTypeResource::class => SubscriptionFeature::StudentBilling,
        FinanceBillResource::class => SubscriptionFeature::StudentBilling,
        FinancePaymentAttemptResource::class => SubscriptionFeature::StudentBilling,
        FinancePaymentResource::class => SubscriptionFeature::StudentBilling,

        AvailableCompetitions::class => SubscriptionFeature::Competition,
        CompetitionRegistrationResource::class => SubscriptionFeature::Competition,
        CompetitionTitles::class => SubscriptionFeature::Competition,
        TournamentTeamResource::class => SubscriptionFeature::Competition,

        AnnouncementResource::class => SubscriptionFeature::Announcement,
        NotificationResource::class => SubscriptionFeature::Announcement,

        CoachAttendanceResource::class => SubscriptionFeature::PersonnelAttendance,
        EmployeeAttendanceResource::class => SubscriptionFeature::PersonnelAttendance,
        StudentLeaveResource::class => SubscriptionFeature::PersonnelAttendance,
        EmployeeLeaveResource::class => SubscriptionFeature::PersonnelAttendance,

        PlayerReportResource::class => SubscriptionFeature::Achievement,
        PlayerAchievementResource::class => SubscriptionFeature::Achievement,
        AchievementTypeResource::class => SubscriptionFeature::Achievement,
        PromotionRunResource::class => SubscriptionFeature::Achievement,
        ProgressionRulesRelationManager::class => SubscriptionFeature::Achievement,

        BillingRuleResource::class => SubscriptionFeature::AdvancedFinance,
        StudentFeeOverrideResource::class => SubscriptionFeature::AdvancedFinance,
        ScholarshipResource::class => SubscriptionFeature::AdvancedFinance,
        ScholarshipStudents::class => SubscriptionFeature::AdvancedFinance,
        StudentScholarshipsRelationManager::class => SubscriptionFeature::AdvancedFinance,

        TenantCmsProfileResource::class => SubscriptionFeature::PublicContent,
        GalleryResource::class => SubscriptionFeature::PublicContent,
        HomeBannerResource::class => SubscriptionFeature::PublicContent,

        MarketplaceProductResource::class => SubscriptionFeature::Marketplace,
        MarketplaceOrderResource::class => SubscriptionFeature::Marketplace,
        MarketplaceCategoryResource::class => SubscriptionFeature::Marketplace,
        MarketplaceQrisResource::class => SubscriptionFeature::Marketplace,

        TournamentResource::class => SubscriptionFeature::Tournament,
        TournamentMatchResource::class => SubscriptionFeature::Tournament,

        InjuryResource::class => SubscriptionFeature::Health,
        InjuryReferralResource::class => SubscriptionFeature::Health,
        HealthPartnerResource::class => SubscriptionFeature::Health,
    ];

    /** @var list<class-string> */
    public const array ALWAYS_OPEN = [
        Dashboard::class,
        TenantProfile::class,
        UserResource::class,
        RoleResource::class,
        SsbWalletEntryResource::class,
        SsbPayoutAccountResource::class,
        Subscription::class,
    ];
}
