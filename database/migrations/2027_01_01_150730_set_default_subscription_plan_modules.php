<?php

use App\Models\SubscriptionPlan;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Isi ketiga paket bawaan: Basic untuk menjalankan SSB, Medium menambah yang dilihat orang tua dan
     * calon siswa, Full menambah pemasukan dan perlindungan. Turnamen internal dikeluarkan dari semua
     * paket, karena SSB mengikuti turnamen LTS lewat Kompetisi dan tidak bisa membuat sendiri.
     */
    public function up(): void
    {
        $basic = ['students', 'personnel', 'training', 'student_billing', 'competition', 'announcement'];
        $medium = [...$basic, 'achievement', 'public_content', 'personnel_attendance'];
        $full = [...$medium, 'marketplace', 'advanced_finance', 'health'];
        $defaults = ['Basic' => $basic, 'Medium' => $medium, 'Full' => $full];

        SubscriptionPlan::query()->each(function (SubscriptionPlan $plan) use ($defaults): void {
            $plan->features = $defaults[$plan->name] ?? array_values(array_diff($plan->features ?? [], ['tournament']));
            $plan->saveQuietly();
        });
    }

    public function down(): void
    {
        //
    }
};
