<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Laravel\Sanctum\PersonalAccessToken;

#[Signature('sanctum:prune-expired-preserving-employees')]
#[Description('Prune expired Sanctum tokens while preserving employee tokens')]
class PruneExpiredSanctumTokens extends Command
{
    public function handle(): int
    {
        $expiration = config('sanctum.expiration');
        $tokenTable = (new PersonalAccessToken)->getTable();

        PersonalAccessToken::query()
            ->where(function (Builder $query) use ($expiration, $tokenTable): void {
                $query->where('expires_at', '<', now()->subHours(24));

                if (is_numeric($expiration) && (int) $expiration > 0) {
                    $query->orWhere(function (Builder $query) use ($expiration, $tokenTable): void {
                        $query
                            ->whereNull('expires_at')
                            ->where('created_at', '<', now()->subMinutes((int) $expiration + 1440))
                            ->where('tokenable_type', User::class)
                            ->whereNotExists(function (QueryBuilder $subQuery) use ($tokenTable): void {
                                $subQuery
                                    ->selectRaw('1')
                                    ->from('employees')
                                    ->whereColumn('employees.user_id', $tokenTable . '.tokenable_id');
                            });
                    });
                }
            })
            ->delete();

        return self::SUCCESS;
    }
}
