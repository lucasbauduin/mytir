<?php

namespace App\Providers;

use App\Contracts\CompetitionCancellationHandler;
use App\Contracts\CompetitionCompletionInspector;
use App\Contracts\CompetitionHistoryInspector;
use App\Contracts\CompetitionRegistrationInspector;
use App\Contracts\SeriesRegistrationInspector;
use App\Services\Club\ClubSettings;
use App\Services\Competition\NoCompetitionExtensions;
use App\Services\Competition\NoRegistrationInspector;
use App\Services\Competition\NoSeriesRegistrationInspector;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(ClubSettings::class);
        $this->app->bind(CompetitionRegistrationInspector::class, NoRegistrationInspector::class);
        $this->app->bind(SeriesRegistrationInspector::class, NoSeriesRegistrationInspector::class);
        $this->app->bind(CompetitionCancellationHandler::class, NoCompetitionExtensions::class);
        $this->app->bind(CompetitionCompletionInspector::class, NoCompetitionExtensions::class);
        $this->app->bind(CompetitionHistoryInspector::class, NoCompetitionExtensions::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Password::defaults(fn () => Password::min(12));

        RateLimiter::for('activation', fn (Request $request) => Limit::perMinute(
            (int) config('account.throttle.activation_per_minute'),
        )->by('activation:'.$request->ip()));

        RateLimiter::for('email-change-confirm', fn (Request $request) => Limit::perMinute(
            (int) config('account.throttle.email_change_confirm_per_minute'),
        )->by('email-change:'.$request->ip()));

        RateLimiter::for('password-reset', fn (Request $request) => [
            Limit::perMinute((int) config('account.throttle.password_reset_per_minute'))->by('reset-ip:'.$request->ip()),
            Limit::perMinute((int) config('account.throttle.password_reset_per_email_per_minute'))
                ->by('reset-email:'.mb_strtolower(trim((string) $request->input('email')))),
        ]);
    }
}
