<?php

namespace App\Providers;

use App\Contracts\AI\AiProviderInterface;
use App\Services\AI\Providers\MockAiProvider;
use App\Services\AI\Providers\OpenAiProvider;
use App\Support\ScopedRouteBindings;
use App\Support\UserDataScope;
use App\Support\ValidateEnvironment;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(AiProviderInterface::class, function () {
            return match (config('ai.provider', 'mock')) {
                'mock'   => new MockAiProvider(),
                'openai' => new OpenAiProvider(),
                default  => throw new InvalidArgumentException(
                    'Unsupported AI provider: ' . config('ai.provider')
                ),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        ValidateEnvironment::assertProductionReady();

        RateLimiter::for('auth-login', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('auth-register', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('auth-password-reset', fn (Request $request) => Limit::perHour(3)->by($request->ip()));
        RateLimiter::for('public-api', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(10)->by($request->user()?->id ?: $request->ip()));

        ScopedRouteBindings::register();

        // Use Bootstrap 5 pagination markup (matches CDN bootstrap.css)
        Paginator::useBootstrapFive();

        View::composer('layouts.app', function ($view) {
            if (!auth()->check() || array_key_exists('sidebarFolders', $view->getData())) {
                return;
            }
            $view->with(
                'sidebarFolders',
                UserDataScope::rootFolders()
                    ->select('id', 'name', 'color')
                    ->limit(20)
                    ->get()
            );
        });
    }
}
