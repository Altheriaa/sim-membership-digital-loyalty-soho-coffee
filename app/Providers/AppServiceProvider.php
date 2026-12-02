<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('customer-check-phone', fn (Request $request): Limit => Limit::perMinute(10)->by((string) $request->ip()));
        RateLimiter::for('customer-send-otp', fn (Request $request): Limit => Limit::perMinute(5)->by((string) $request->ip()));
        RateLimiter::for('customer-verify-otp', fn (Request $request): Limit => Limit::perMinute(10)->by((string) $request->ip()));
        RateLimiter::for('customer-resend-otp', fn (Request $request): Limit => Limit::perMinute(5)->by((string) $request->ip()));
        RateLimiter::for('customer-pin-reset-request', fn (Request $request): Limit => Limit::perMinute(5)->by(($request->user('customer')?->id ?? 'guest').'|'.$request->ip()));
        RateLimiter::for('customer-pin-reset-confirm', fn (Request $request): Limit => Limit::perMinute(10)->by(($request->user('customer')?->id ?? 'guest').'|'.$request->ip()));
    }
}
