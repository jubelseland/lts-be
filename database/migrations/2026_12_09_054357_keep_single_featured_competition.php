<?php

use App\Models\Competition;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Keep only the most recently updated featured competition.
     */
    public function up(): void
    {
        $keptId = Competition::query()
            ->where('is_featured', true)
            ->orderByDesc('updated_at')
            ->orderByDesc('created_at')
            ->value('id');

        if ($keptId === null) {
            return;
        }

        Competition::query()
            ->whereKeyNot($keptId)
            ->where('is_featured', true)
            ->update(['is_featured' => false]);
    }

    public function down(): void {}
};
