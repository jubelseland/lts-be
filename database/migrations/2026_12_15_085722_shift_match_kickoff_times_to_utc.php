<?php

use App\Support\TenantTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Kickoff times were typed in WIB but stored as if they were UTC. Reinterpret
     * each stored wall-clock value as WIB so the column holds the true UTC moment.
     */
    public function up(): void
    {
        $this->rewriteKickoffs(
            fn (string $wallClock): CarbonImmutable => TenantTimezone::fromLocal($wallClock),
        );
    }

    public function down(): void
    {
        $this->rewriteKickoffs(
            fn (string $wallClock): CarbonImmutable => CarbonImmutable::parse($wallClock, 'UTC')
                ->timezone(TenantTimezone::DEFAULT)
                ->shiftTimezone('UTC'),
        );
    }

    /**
     * @param  callable(string): CarbonImmutable  $convert
     */
    private function rewriteKickoffs(callable $convert): void
    {
        DB::table('matches')
            ->whereNotNull('kickoff_at')
            ->orderBy('id')
            ->select(['id', 'kickoff_at'])
            ->chunkById(200, function ($matches) use ($convert): void {
                foreach ($matches as $match) {
                    $wallClock = CarbonImmutable::parse($match->kickoff_at, 'UTC')->utc()->format('Y-m-d H:i:s');

                    DB::table('matches')
                        ->where('id', $match->id)
                        ->update(['kickoff_at' => $convert($wallClock)->utc()->format('Y-m-d H:i:s')]);
                }
            });
    }
};
