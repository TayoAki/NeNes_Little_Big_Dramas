<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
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
        Gate::define('admin', fn (User $user) => $user->role === 'admin');
        Gate::define('studio', fn (User $user) => in_array($user->role, ['admin', 'creator'], true));
        Gate::define('view-studio-asset', fn (?User $user, object $asset) => $asset->status === 'published'
            || $user?->can('admin')
            || ($user?->can('studio') && $asset->owner_id === $user->id));
    }
}
