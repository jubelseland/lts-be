<?php

use Database\Seeders\DevelopmentFeatureDataSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (app()->environment(['local', 'staging', 'development']) || config('app.env') !== 'production') {
            Artisan::call('db:seed', [
                '--class' => DevelopmentFeatureDataSeeder::class,
                '--force' => true,
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};
