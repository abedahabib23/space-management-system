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
        Gate::define('manage-staff', fn (User $user): bool => $user->isAdmin());
        Gate::define('manage-plans', fn (User $user): bool => $user->isAdmin());
        Gate::define('toggle-subscriber', fn (User $user): bool => $user->isAdmin());
        Gate::define('cancel-subscription', fn (User $user): bool => $user->isAdmin());
        Gate::define('delete-usage', fn (User $user): bool => $user->isAdmin());
        Gate::define('void-payment', fn (User $user): bool => $user->isAdmin());
        Gate::define('view-payment-totals', fn (User $user): bool => $user->isAdmin());
    }
}
