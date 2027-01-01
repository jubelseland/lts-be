<?php

use App\Models\SubscriptionPlan;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Basic mendapat Konten publik agar setiap SSB bisa mengisi profilnya di direktori LTS, sedangkan
     * Pengumuman pindah ke Medium bersama Rapor dan Absensi personel. Full tetap berisi semua modul.
     */
    public function up(): void
    {
        $basic = ['students', 'personnel', 'training', 'student_billing', 'competition', 'public_content'];
        $defaults = [
            'Basic' => $basic,
            'Medium' => [...$basic, 'achievement', 'announcement', 'personnel_attendance'],
        ];

        SubscriptionPlan::query()->whereIn('name', array_keys($defaults))->each(function (SubscriptionPlan $plan) use ($defaults): void {
            $plan->features = $defaults[$plan->name];
            $plan->saveQuietly();
        });
    }

    public function down(): void
    {
        //
    }
};
