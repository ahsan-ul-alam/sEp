<?php

namespace App\Providers;

use App\Models\User;
use App\Services\SettingsService;
use App\Services\ShiftResolutionService;
use App\Services\WorkCalendarService;
use App\Support\Permissions;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(SettingsService::class);
        $this->app->scoped(ShiftResolutionService::class);
        $this->app->scoped(WorkCalendarService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        foreach (array_keys(Permissions::all()) as $permission) {
            Gate::define($permission, fn (User $user): bool => $user->is_active && $user->hasPermission($permission));
        }

        Password::defaults(fn () => Password::min(8)->letters()->mixedCase()->numbers());

        RateLimiter::for('attendance', fn (Request $request) => Limit::perMinute(10)->by('attendance|'.($request->user()?->id ?: $request->ip())));
        RateLimiter::for('password-reset', fn (Request $request) => Limit::perMinute(5)->by('reset|'.$request->ip()));
        RateLimiter::for('ajax', fn (Request $request) => Limit::perMinute(120)->by('ajax|'.($request->user()?->id ?: $request->ip())));

        Paginator::defaultView('components.pagination');

        View::composer('components.layouts.app', function ($view): void {
            $user = auth()->user();
            $view->with('unreadNotificationCount', $user ? $user->unreadNotifications()->count() : 0);
        });
    }
}
