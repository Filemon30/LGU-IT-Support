<?php

namespace App\Providers;

use App\Http\Controllers\SubmitRequestController;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\EnsureUserIsLoggedIn;
use App\Http\Middleware\EnsureUserIsNotAdmin;
use App\Models\Barangay;
use App\Models\Category;
use App\Models\Division;
use App\Models\Issue;
use App\Models\Office;
use App\Models\PriorityLevel;
use App\Models\SystemSetting;
use App\Models\Ticket;
use App\Models\UserInformation;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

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
        RateLimiter::for('login', function (Request $request) {
            $ip = $request->ip();
            $email = $request->input('email');
            $email = is_string($email) ? strtolower($email) : '';

            return [
                Limit::perMinute(20)->by($ip),
                Limit::perMinute(6)->by(hash('sha256', $email).'|'.$ip),
            ];
        });

        Livewire::addPersistentMiddleware([
            EnsureUserIsLoggedIn::class,
            EnsureUserIsAdmin::class,
            EnsureUserIsNotAdmin::class,
        ]);

        foreach ([Category::class, Issue::class, PriorityLevel::class, UserInformation::class] as $model) {
            $model::updated(fn () => Ticket::invalidateStatistics());
            $model::deleted(fn () => Ticket::invalidateStatistics());
        }

        $clearFormOptions = fn () => DB::afterCommit(fn () => Cache::forget(SubmitRequestController::FORM_OPTIONS_CACHE));
        foreach ([Barangay::class, Office::class, Division::class, Category::class, Issue::class] as $model) {
            $model::saved($clearFormOptions);
            $model::deleted($clearFormOptions);
        }

        // TLS-terminating hosts can forward HTTPS requests to Apache over HTTP.
        if ($this->app->environment('production') && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        View::composer('layouts.app', function ($view) {
            $view->with('systemSettings', SystemSetting::current());
        });
    }
}
