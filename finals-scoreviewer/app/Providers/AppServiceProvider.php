<?php

namespace App\Providers;

use App\Models\StudentScore;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpFoundation\Response;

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
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        if (config('app.trust_hosting_proxy')) {
            TrustProxies::at('*');
            TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
        }
        if (app()->environment('production')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }



        Gate::define('manage-scores', fn(User $user): bool => $user->is_admin === true);
        RateLimiter::for('admin-login', fn(Request $request) => Limit::perMinute(5)->by($request->ip()));

        RateLimiter::for('score-lookup', function (Request $request): array {
            $throttled = fn (Request $request, array $headers) => response()->view('scores', [
                'classes' => StudentScore::DEPARTMENTS,
                'score' => null,
                'message' => 'Too many score lookups. Wait a minute and try again.',
            ], Response::HTTP_TOO_MANY_REQUESTS, $headers);

            return [
                Limit::perMinute(8)->by('session:'.$request->session()->getId())->response($throttled),
                Limit::perMinute(60)->by('failed-ip:'.$request->ip())
                    ->after(fn (Response $response): bool => in_array($response->getStatusCode(), [
                        Response::HTTP_NOT_FOUND,
                        Response::HTTP_UNPROCESSABLE_ENTITY,
                    ], true))
                    ->response($throttled),
            ];
        });
    }
}
