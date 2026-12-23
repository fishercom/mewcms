<?php

namespace App\Providers;

use App\Ai\AiManager;
use App\Models\AdmAction;
use App\Models\UserLogin;
use App\Support\AdminActivity;
use App\Support\Locales;
use App\Support\PublicSsrGateway;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Inertia\Ssr\Gateway;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Only public pages are server-rendered
        $this->app->singleton(Gateway::class, PublicSsrGateway::class);
        $this->app->singleton(AiManager::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Pagination links keep the language prefix the address came with ("/en/blog?page=2")
        Paginator::currentPathResolver(function (): string {
            $request = $this->app['request'];
            $original = $request->attributes->get(Locales::ORIGINAL_URI);

            return $original ? $request->getSchemeAndHttpHost().strtok($original, '?') : $request->url();
        });

        Event::listen(function (Login $event): void {
            // A "remember me" cookie restoring a session is not a new sign-in
            if (Auth::guard($event->guard)->viaRemember()) {
                return;
            }
            AdminActivity::record('login', AdmAction::LOGIN, 'Inicio de sesión', userId: $event->user->getAuthIdentifier());
            UserLogin::record((int) $event->user->getAuthIdentifier(), true, request());
        });
        Event::listen(function (Failed $event): void {
            // Only attempts on an existing account: the owner sees someone trying it
            if ($event->user) {
                UserLogin::record((int) $event->user->getAuthIdentifier(), false, request());
            }
        });
        Event::listen(function (Logout $event): void {
            if ($event->user) {
                AdminActivity::record('login', AdmAction::LOGOUT, 'Cierre de sesión', userId: $event->user->getAuthIdentifier());
            }
        });

        // Public contact forms: limit spam bursts per visitor
        // Each AI call costs money: a per-user hourly cap on top of the monthly budget
        RateLimiter::for('ai', fn (Request $request): Limit => Limit::perHour(max(1, (int) config('ai.rate_limit')))
            ->by('ai:'.$request->user()?->id)
            ->response(fn () => response()->json(['message' => __('Has hecho muchas solicitudes al asistente IA. Inténtalo de nuevo en un rato.')], 429)));

        RateLimiter::for('form-submissions', fn (Request $request): array => [
            Limit::perMinute(5)->by($request->ip()),
            Limit::perDay(50)->by($request->ip()),
        ]);

        if (
            app()->environment('production') ||
            str_starts_with((string) config('app.url'), 'https://') ||
            (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
        ) {
            URL::forceScheme('https');
        }
    }
}
