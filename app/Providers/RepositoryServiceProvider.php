<?php

namespace App\Providers;

use App\Repositories\Contracts\CalendarEventRepositoryInterface;
use App\Repositories\Contracts\CoachProfileRepositoryInterface;
use App\Repositories\Contracts\CoachSquadAssignmentRepositoryInterface;
use App\Repositories\Contracts\EmployeeRepositoryInterface;
use App\Repositories\Contracts\NotificationRepositoryInterface;
use App\Repositories\Contracts\SquadMembershipRepositoryInterface;
use App\Repositories\Contracts\SquadRepositoryInterface;
use App\Repositories\Contracts\StudentAttendanceEntryRepositoryInterface;
use App\Repositories\Contracts\StudentGuardianRepositoryInterface;
use App\Repositories\Contracts\StudentRepositoryInterface;
use App\Repositories\Contracts\TrainingScheduleTemplateRepositoryInterface;
use App\Repositories\Contracts\TrainingSessionRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Repositories\Eloquent\EloquentCalendarEventRepository;
use App\Repositories\Eloquent\EloquentCoachProfileRepository;
use App\Repositories\Eloquent\EloquentCoachSquadAssignmentRepository;
use App\Repositories\Eloquent\EloquentEmployeeRepository;
use App\Repositories\Eloquent\EloquentNotificationRepository;
use App\Repositories\Eloquent\EloquentSquadMembershipRepository;
use App\Repositories\Eloquent\EloquentSquadRepository;
use App\Repositories\Eloquent\EloquentStudentAttendanceEntryRepository;
use App\Repositories\Eloquent\EloquentStudentGuardianRepository;
use App\Repositories\Eloquent\EloquentStudentRepository;
use App\Repositories\Eloquent\EloquentTrainingScheduleTemplateRepository;
use App\Repositories\Eloquent\EloquentTrainingSessionRepository;
use App\Repositories\Eloquent\EloquentUserRepository;
use Illuminate\Support\ServiceProvider;

class RepositoryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $bindings = [
            EmployeeRepositoryInterface::class => EloquentEmployeeRepository::class,
            CoachProfileRepositoryInterface::class => EloquentCoachProfileRepository::class,
            StudentGuardianRepositoryInterface::class => EloquentStudentGuardianRepository::class,
            StudentRepositoryInterface::class => EloquentStudentRepository::class,
            SquadRepositoryInterface::class => EloquentSquadRepository::class,
            SquadMembershipRepositoryInterface::class => EloquentSquadMembershipRepository::class,
            CoachSquadAssignmentRepositoryInterface::class => EloquentCoachSquadAssignmentRepository::class,
            TrainingScheduleTemplateRepositoryInterface::class => EloquentTrainingScheduleTemplateRepository::class,
            TrainingSessionRepositoryInterface::class => EloquentTrainingSessionRepository::class,
            CalendarEventRepositoryInterface::class => EloquentCalendarEventRepository::class,
            StudentAttendanceEntryRepositoryInterface::class => EloquentStudentAttendanceEntryRepository::class,
            NotificationRepositoryInterface::class => EloquentNotificationRepository::class,
            UserRepositoryInterface::class => EloquentUserRepository::class,
        ];

        foreach ($bindings as $abstract => $concrete) {
            $this->app->bind($abstract, $concrete);
        }
    }
}
