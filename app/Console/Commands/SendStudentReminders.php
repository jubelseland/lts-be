<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\StudentReminderService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('student-reminders:send')]
#[Description('Kirim pengingat tagihan jatuh tempo dan latihan besok ke siswa')]
class SendStudentReminders extends Command
{
    public function handle(StudentReminderService $reminders): int
    {
        $bills = 0;
        $training = 0;

        Tenant::query()->where('status', 'active')->each(function (Tenant $tenant) use ($reminders, &$bills, &$training): void {
            $sent = $reminders->sendForTenant($tenant);
            $bills += $sent['bills'];
            $training += $sent['training'];
        });

        $this->info("{$bills} pengingat tagihan dan {$training} pengingat latihan dibuat.");

        return self::SUCCESS;
    }
}
