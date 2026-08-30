<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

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
        Sanctum::authenticateAccessTokensUsing(function ($accessToken, bool $isValid) {
            if (! $isValid) {
                return false;
            }

            $idleHours = $accessToken->name === 'remember' ? 12 : 1;
            $lastActive = $accessToken->last_used_at ?? $accessToken->created_at;

            return $lastActive->gt(now()->subHours($idleHours));
        });
    }
}
