<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;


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
        // Force HTTPS in production
        if (config('app.env') === 'production') {
            URL::forceScheme('https');
        }


// inside boot()
        Event::listen(Login::class, fn (Login $event) => $event->user->ensurePatientRecord());

        // Blade Component Aliases for main feature modules
        Blade::anonymousComponentPath(resource_path('views/components/main/dashboard'), 'dashboard');
        Blade::anonymousComponentPath(resource_path('views/components/main/dashboard/finance'), 'finance');
        Blade::anonymousComponentPath(resource_path('views/components/main/dashboard/hr'), 'hr');
        Blade::anonymousComponentPath(resource_path('views/components/main/dashboard/logistics'), 'logistics');
        Blade::anonymousComponentPath(resource_path('views/components/main/dashboard/sales'), 'sales');
        Blade::anonymousComponentPath(resource_path('views/components/main/dashboard/ai'), 'ai-dashboard');
        Blade::anonymousComponentPath(resource_path('views/components/main/ai-assistant'), 'ai');
        Blade::anonymousComponentPath(resource_path('views/components/main/e-commerce'), 'ecommerce');
        Blade::anonymousComponentPath(resource_path('views/components/main/forms'), 'form');
        Blade::anonymousComponentPath(resource_path('views/components/main/profile'), 'profile');
        Blade::anonymousComponentPath(resource_path('views/components/main/tables'), 'tables');
        Blade::anonymousComponentPath(resource_path('views/components/main/task'), 'task');
        Blade::anonymousComponentPath(resource_path('views/components/main/pages/faq'), 'faq');
        Blade::anonymousComponentPath(resource_path('views/components/main/pages/file-manager'), 'file-manager');
        Blade::anonymousComponentPath(resource_path('views/components/main/pages/pricing-tables'), 'pricing');
        Blade::anonymousComponentPath(resource_path('views/components/main/pages/integrations'), 'integration');

        // Time picker: staff load many days in a row, guests stay limited
        RateLimiter::for('slots', fn (Request $request) => in_array($request->user()?->role, ['admin', 'dentist', 'receptionist'])
            ? Limit::perMinute(600)->by('slots-user-'.$request->user()->id)
            : Limit::perMinute(60)->by('slots-ip-'.$request->ip()));

        Gate::define('view-appointments', fn (User $user) =>
        in_array($user->role, ['admin', 'dentist', 'receptionist', 'assistant']));

        Gate::define('view-invoices', fn (User $user) =>
        in_array($user->role, ['admin', 'receptionist']));

        Gate::define('view-stock', fn (User $user) =>
        in_array($user->role, ['admin', 'assistant']));
    }

}
