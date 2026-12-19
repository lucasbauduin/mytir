<?php

namespace App\Providers;

use App\Contracts\CompetitionCancellationHandler;
use App\Contracts\CompetitionCompletionInspector;
use App\Contracts\CompetitionHistoryInspector;
use App\Contracts\CompetitionRegistrationInspector;
use App\Contracts\RegistrationCancelledHandler;
use App\Contracts\RegistrationCreatedHandler;
use App\Contracts\RegistrationResultInspector;
use App\Contracts\RegistrationSeriesChangedHandler;
use App\Contracts\SeriesCancellationHandler;
use App\Contracts\SeriesRegistrationInspector;
use App\Models\DisabledPersonalAccessToken;
use App\Policies\StatsPolicy;
use App\Services\Club\ClubSettings;
use App\Services\Competition\CancelCompetitionSeries;
use App\Services\Competition\CompetitionCompletionRules;
use App\Services\Competition\CompetitionSeriesHistoryInspector;
use App\Services\CompetitorDeactivationHooks;
use App\Services\Registration\CancelFutureRegistrations;
use App\Services\Registration\CancelSeriesRegistrations;
use App\Services\Registration\EloquentRegistrationResultInspector;
use App\Services\Registration\NotifyRegistrationCancelled;
use App\Services\Registration\NotifyRegistrationCreated;
use App\Services\Registration\NotifyRegistrationSeriesChanged;
use App\Services\Registration\RegistrationInspector;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(ClubSettings::class);
        $this->app->bind(CompetitionRegistrationInspector::class, RegistrationInspector::class);
        $this->app->bind(RegistrationCreatedHandler::class, NotifyRegistrationCreated::class);
        $this->app->bind(SeriesRegistrationInspector::class, RegistrationInspector::class);
        $this->app->bind(CompetitionCancellationHandler::class, CancelCompetitionSeries::class);
        $this->app->bind(CompetitionCompletionInspector::class, CompetitionCompletionRules::class);
        $this->app->bind(CompetitionHistoryInspector::class, CompetitionSeriesHistoryInspector::class);
        $this->app->bind(SeriesCancellationHandler::class, CancelSeriesRegistrations::class);
        $this->app->bind(RegistrationCancelledHandler::class, NotifyRegistrationCancelled::class);
        $this->app->bind(RegistrationSeriesChangedHandler::class, NotifyRegistrationSeriesChanged::class);
        $this->app->bind(RegistrationResultInspector::class, EloquentRegistrationResultInspector::class);
        $this->app->tag(CancelFutureRegistrations::class, CompetitorDeactivationHooks::TAG);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('view-stats', [StatsPolicy::class, 'view']);

        Sanctum::usePersonalAccessTokenModel(DisabledPersonalAccessToken::class);

        Password::defaults(fn () => Password::min(12));

        RateLimiter::for('activation', fn (Request $request) => Limit::perMinute(
            (int) config('account.throttle.activation_per_minute'),
        )->by('activation:'.$request->ip()));

        RateLimiter::for('email-change-confirm', fn (Request $request) => Limit::perMinute(
            (int) config('account.throttle.email_change_confirm_per_minute'),
        )->by('email-change:'.$request->ip()));

        RateLimiter::for('history-export', fn (Request $request) => Limit::perMinute(10)->by('history-export:'.$request->user()?->id));

        RateLimiter::for('registrations-export', fn (Request $request) => Limit::perMinute(10)->by('registrations-export:'.$request->user()?->id));

        RateLimiter::for('api', fn (Request $request) => $request->routeIs('registrations.export', 'me.history.export')
            ? Limit::none()
            : Limit::perMinute((int) config('account.throttle.api_per_minute'))->by('api:'.($request->user()?->id ?? $request->ip())));

        RateLimiter::for('password-reset', fn (Request $request) => [
            Limit::perMinute((int) config('account.throttle.password_reset_per_minute'))->by('reset-ip:'.$request->ip()),
            Limit::perMinute((int) config('account.throttle.password_reset_per_email_per_minute'))
                ->by('reset-email:'.mb_strtolower(trim((string) $request->input('email')))),
        ]);
    }
}
