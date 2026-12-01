<?php

namespace Database\Seeders;

use App\Services\LtsAuthorizationSynchronizer;
use Illuminate\Database\Seeder;

class LtsAuthorizationSeeder extends Seeder
{
    public function run(LtsAuthorizationSynchronizer $synchronizer): void
    {
        $synchronizer->sync();
    }
}
