<?php

namespace App\Providers;

use App\Models\User;
use App\Release;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Support\Facades\Gate;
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
        if (config('cache.default') === 'redis') {
            $this->app['router']->aliasMiddleware('throttle', ThrottleRequestsWithRedis::class);
        }
        RateLimiter::for('viewer', fn ($r) => [
            Limit::perMinute(90)->by('viewer:'.($r->user()?->id ?? $r->session()->getId())),
            Limit::perMinute(3000)->by('network:'.$r->ip()),
        ]);
        RateLimiter::for('signin', fn ($r) => [
            Limit::perMinute(6)->by('login:'.hash('sha256', strtolower(trim((string) $r->string('email'))).'|'.$r->ip())),
            Limit::perMinute(90)->by('login-network:'.$r->ip()),
        ]);
        Gate::define('admin', fn (User $user) => $user->role === 'admin');
        Gate::define('studio', fn (User $user) => in_array($user->role, ['admin', 'creator'], true));
        Gate::define('view-studio-asset', fn (?User $user, object $asset) => Release::allows($user, $asset));
    }
}
