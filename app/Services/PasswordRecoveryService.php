<?php

namespace App\Services;

use App\Enums\OneTimeCodePurpose;
use App\Exceptions\OneTimeCodeThrottledException;
use App\Models\LtsUser;
use App\Models\PlatformUser;
use App\Models\User;
use App\Notifications\OneTimeCodeNotification;
use App\Support\EmailNormalizer;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Resets a forgotten password with a code emailed to the account address.
 *
 * The dashboard login page serves SSB, LTS and Platform accounts, so a reset there updates every
 * account that shares the proven email. The mobile API only knows SSB accounts.
 */
class PasswordRecoveryService
{
    /** @var list<class-string<User|LtsUser|PlatformUser>> */
    public const DASHBOARD_ACCOUNTS = [User::class, LtsUser::class, PlatformUser::class];

    /** @var list<class-string<User>> */
    public const API_ACCOUNTS = [User::class];

    public function __construct(
        private readonly OneTimeCodeService $codes,
    ) {}

    /**
     * A code is recorded whether or not the email belongs to an account, so the response
     * and the resend limits never reveal which addresses are registered.
     *
     * @param  list<class-string<User|LtsUser|PlatformUser>>  $accountTypes
     *
     * @throws OneTimeCodeThrottledException
     */
    public function sendCode(string $email, array $accountTypes): void
    {
        $email = EmailNormalizer::normalize($email) ?? '';
        $code = $this->codes->issue(OneTimeCodePurpose::PasswordReset, $email);

        if ($this->accounts($email, $accountTypes)->isEmpty()) {
            return;
        }

        Notification::route('mail', $email)
            ->notify(new OneTimeCodeNotification(OneTimeCodePurpose::PasswordReset, $code));
    }

    /**
     * Returns false when no account matches or the code is wrong, expired, or already used.
     *
     * @param  list<class-string<User|LtsUser|PlatformUser>>  $accountTypes
     */
    public function reset(string $email, string $code, string $password, array $accountTypes): bool
    {
        $email = EmailNormalizer::normalize($email) ?? '';
        $accounts = $this->accounts($email, $accountTypes);

        if ($accounts->isEmpty() || ! $this->codes->consume(OneTimeCodePurpose::PasswordReset, $email, $code)) {
            return false;
        }

        DB::transaction(function () use ($accounts, $password): void {
            foreach ($accounts as $account) {
                $account->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                if ($account instanceof User) {
                    $account->tokens()->delete();
                }
            }
        });

        $accounts->each(fn (User | LtsUser | PlatformUser $account) => event(new PasswordReset($account)));

        return true;
    }

    /**
     * @param  list<class-string<User|LtsUser|PlatformUser>>  $accountTypes
     * @return Collection<int, User|LtsUser|PlatformUser>
     */
    private function accounts(string $email, array $accountTypes): Collection
    {
        $accounts = new Collection;

        if ($email === '') {
            return $accounts;
        }

        foreach ($accountTypes as $type) {
            foreach ($type::query()->where('email', $email)->get() as $account) {
                $accounts->push($account);
            }
        }

        return $accounts;
    }
}
