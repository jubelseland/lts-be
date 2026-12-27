<?php

namespace App\Providers;

use App\Contracts\AdministrativeRegionProvider;
use App\Contracts\BtnInboundInquiryAuthenticator;
use App\Contracts\BtnInboundPaymentAuthenticator;
use App\Http\Responses\UnifiedLogoutResponse;
use App\Models\LtsDatabaseNotification;
use App\Models\LtsTenantActionAudit;
use App\Models\Notification;
use App\Models\PlatformDatabaseNotification;
use App\Models\User;
use App\Observers\NotificationObserver;
use App\Observers\OperatorNotificationObserver;
use App\Services\BtnHmacInboundPaymentAuthenticator;
use App\Services\LtsTenantActionAuditor;
use App\Services\UnavailableBtnInboundInquiryAuthenticator;
use App\Services\WilayahAdministrativeRegionProvider;
use App\Support\QueryMemo;
use App\Support\SubscriptionNavigationManager;
use App\Support\WindowsSafeBladeFilesystem;
use Filament\Auth\Http\Responses\Contracts\LogoutResponse;
use Filament\Navigation\NavigationManager;
use Illuminate\Auth\SessionGuard;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    private const DASHBOARD_REMEMBER_MINUTES = 1440;

    public function register(): void
    {
        $this->app->scoped(QueryMemo::class);
        $this->app->scoped(NavigationManager::class, fn (): SubscriptionNavigationManager => new SubscriptionNavigationManager);

        $this->app->extend('files', static function (Filesystem $filesystem): Filesystem {
            return PHP_OS_FAMILY === 'Windows'
                ? new WindowsSafeBladeFilesystem
                : $filesystem;
        });

        $this->app->bind(BtnInboundPaymentAuthenticator::class, BtnHmacInboundPaymentAuthenticator::class);
        $this->app->bind(BtnInboundInquiryAuthenticator::class, UnavailableBtnInboundInquiryAuthenticator::class);
        $this->app->bind(AdministrativeRegionProvider::class, WilayahAdministrativeRegionProvider::class);
        $this->app->bind(LogoutResponse::class, UnifiedLogoutResponse::class);
    }

    public function boot(): void
    {
        Notification::observe(NotificationObserver::class);
        LtsDatabaseNotification::observe(OperatorNotificationObserver::class);
        PlatformDatabaseNotification::observe(OperatorNotificationObserver::class);
        Event::listen(QueryExecuted::class, fn (QueryExecuted $query) => app(QueryMemo::class)->forgetWrittenBy($query->sql));
        Event::listen([TransactionBeginning::class, TransactionRolledBack::class], fn () => app(QueryMemo::class)->flush());
        Event::listen('eloquent.*', function (string $eventName, array $payload): void {
            if (preg_match('/^eloquent\.(created|updated|deleted|forceDeleted|restored): /', $eventName, $matches) !== 1) {
                return;
            }

            $model = $payload[0] ?? null;

            if ($model instanceof Model && ! $model instanceof LtsTenantActionAudit) {
                app(LtsTenantActionAuditor::class)->recordModelMutation($matches[1], $model);
            }
        });
        Livewire::listen('request', function (array $components): void {
            app(LtsTenantActionAuditor::class)->captureLivewireActionMethods($components);
        });
        Livewire::listen('response', function (array $payload): void {
            app(LtsTenantActionAuditor::class)->recordLivewireAction(request());
        });
        Model::unguard();
        JsonResource::withoutWrapping();

        Auth::resolved(function (AuthFactory $auth): void {
            $guard = $auth->guard('web');

            if ($guard instanceof SessionGuard) {
                $guard->setRememberDuration(self::DASHBOARD_REMEMBER_MINUTES);
            }
        });

        Sanctum::authenticateAccessTokensUsing(function (PersonalAccessToken $accessToken, bool $isValid): bool {
            $user = $accessToken->tokenable;

            if (! $user instanceof User || ! $user->shouldUseNonExpiringAuthentication()) {
                return $isValid;
            }

            return ! $accessToken->expires_at || ! $accessToken->expires_at->isPast();
        });

        RateLimiter::for('api-login', function (Request $request): Limit {
            return Limit::perMinute(5)->by($request->ip());
        });

        RateLimiter::for('ppdb-public', function (Request $request): Limit {
            return Limit::perMinute(20)->by($request->ip());
        });

        RateLimiter::for('tenant-application-page', function (Request $request): Limit {
            return Limit::perMinute(60)->by($request->ip());
        });

        RateLimiter::for('tenant-application-regions', function (Request $request): Limit {
            return Limit::perMinute(120)->by($request->ip());
        });

        RateLimiter::for('tenant-application-slug-check', function (Request $request): Limit {
            return Limit::perMinute(90)->by($request->ip());
        });

        RateLimiter::for('tenant-application-submit', function (Request $request): Limit {
            return Limit::perMinute(10)->by($request->ip());
        });

        RateLimiter::for('tenant-application-email-code', function (Request $request): array {
            return [
                Limit::perMinute(3)->by('minute:' . $request->ip()),
                Limit::perDay(20)->by('day:' . $request->ip()),
            ];
        });

        RateLimiter::for('tenant-application-email-verify', function (Request $request): Limit {
            return Limit::perMinute(10)->by($request->ip());
        });

        if (app()->environment('production')) {
            URL::forceScheme('https');
        }
    }
}
