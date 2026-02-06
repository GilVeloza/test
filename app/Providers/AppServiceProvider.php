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
        $this->app->singleton(\App\Services\MewsApiClient::class);
        $this->app->singleton(\App\Services\MewsAvailabilityService::class);
        $this->app->singleton(\App\Services\MewsReservationService::class);
        $this->app->singleton(\App\Services\DialogflowService::class);
        $this->app->singleton(\App\Services\ChatbotResponseFormatter::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();
    }

    /**
     * Configure the rate limiters for the application.
     */
    protected function configureRateLimiting(): void
    {
        // General API rate limit: 100 requests per hour per token
        RateLimiter::for('api', function (Request $request) {
            $key = $request->user()?->id ?: $request->ip();

            return Limit::perHour(100)
                ->by($key)
                ->response(function () {
                    return response()->json([
                        'message' => 'Too many requests. Please try again later.',
                    ], 429);
                });
        });

        // Availability endpoint: stricter limit (100 requests per hour)
        RateLimiter::for('availability', function (Request $request) {
            $key = 'availability:' . ($request->user()?->id ?: $request->ip());

            return Limit::perHour(100)
                ->by($key)
                ->response(function () {
                    return response()->json([
                        'message' => 'Rate limit exceeded for availability endpoint. Please try again later.',
                    ], 429);
                });
        });
    }
}
