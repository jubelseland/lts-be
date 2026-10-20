<?php

namespace App\Providers;

use App\Contracts\BtnInboundInquiryAuthenticator;
use App\Contracts\BtnInboundPaymentAuthenticator;
use App\Models\Notification;
use App\Models\User;
use App\Observers\NotificationObserver;
use App\Services\BtnHmacInboundPaymentAuthenticator;
use App\Services\UnavailableBtnInboundInquiryAuthenticator;
use Illuminate\Auth\SessionGuard;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    private const DASHBOARD_REMEMBER_MINUTES = 1440;

    public function register(): void
    {
        $this->app->bind(BtnInboundPaymentAuthenticator::class, BtnHmacInboundPaymentAuthenticator::class);
        $this->app->bind(BtnInboundInquiryAuthenticator::class, UnavailableBtnInboundInquiryAuthenticator::class);
    }

    public function boot(): void
    {
        Notification::observe(NotificationObserver::class);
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

        RateLimiter::for('api-passkey', function (Request $request): Limit {
            return Limit::perMinute(10)->by($request->ip());
        });

        RateLimiter::for('ppdb-public', function (Request $request): Limit {
            return Limit::perMinute(20)->by($request->ip());
        });

        if (app()->environment('production')) {
            URL::forceScheme('https');
        }
    }
}
