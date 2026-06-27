<?php

namespace App\Providers;

use App\Contracts\AI\AiProviderInterface;
use App\Services\AI\Providers\MockAiProvider;
use App\Services\AI\Providers\OpenAiProvider;
use App\Support\UserDataScope;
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
