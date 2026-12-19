<?php

use App\Http\Controllers\Api\V1\AccountActivationController;
use App\Http\Controllers\Api\V1\AgeCategoryController;
use App\Http\Controllers\Api\V1\AttendanceController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ClubSettingController;
use App\Http\Controllers\Api\V1\CompetitionController;
use App\Http\Controllers\Api\V1\DisciplineController;
use App\Http\Controllers\Api\V1\EmailLogController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\InvitationController;
use App\Http\Controllers\Api\V1\LoginHistoryController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MeSessionController;
use App\Http\Controllers\Api\V1\MyDashboardController;
use App\Http\Controllers\Api\V1\MyHistoryController;
use App\Http\Controllers\Api\V1\MyHistoryExportController;
use App\Http\Controllers\Api\V1\NewsController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PasswordResetController;
use App\Http\Controllers\Api\V1\ProfileSecurityController;
use App\Http\Controllers\Api\V1\RegistrationController;
use App\Http\Controllers\Api\V1\RegistrationExportController;
use App\Http\Controllers\Api\V1\ResultController;
use App\Http\Controllers\Api\V1\SeasonCategoryRuleController;
use App\Http\Controllers\Api\V1\SeasonController;
use App\Http\Controllers\Api\V1\SeriesController;
use App\Http\Controllers\Api\V1\ShootingRangeController;
use App\Http\Controllers\Api\V1\StatsController;
use App\Http\Controllers\Api\V1\UserAccountController;
use App\Http\Controllers\Api\V1\UserCategoryController;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class)->name('health');

Route::prefix('auth')->group(function () {
    Route::get('/csrf-cookie', [AuthController::class, 'csrfCookie'])->name('auth.csrf-cookie');
    Route::post('/login', [AuthController::class, 'login'])->name('auth.login');
    Route::post('/logout', [AuthController::class, 'logout'])
        ->middleware(['auth:sanctum', 'session.policy'])
        ->name('auth.logout');
    Route::post('/activate', AccountActivationController::class)
        ->middleware('throttle:activation')->name('auth.activate');
    Route::post('/confirm-email-change', [ProfileSecurityController::class, 'confirmEmailChange'])
        ->middleware('throttle:email-change-confirm')->name('auth.confirm-email-change');
    Route::post('/reauthenticate', [ProfileSecurityController::class, 'reauthenticate'])
        ->middleware(['auth:sanctum', 'session.policy'])->name('auth.reauthenticate');
    Route::post('/forgot-password', [PasswordResetController::class, 'forgot'])
        ->middleware('throttle:password-reset')->name('auth.forgot-password');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])
        ->middleware('throttle:password-reset')->name('auth.reset-password');
});

Route::middleware(['auth:sanctum', 'session.policy', 'throttle:api'])->group(function () {
    Route::get('/me', MeController::class)->name('me');
    Route::patch('/me', [MeController::class, 'update'])->name('me.update');
    Route::post('/me/password', [ProfileSecurityController::class, 'changePassword'])->name('me.password');
    Route::post('/me/email-change', [ProfileSecurityController::class, 'requestEmailChange'])
        ->middleware('reauth')->name('me.email-change');
    Route::get('/me/sessions', [MeSessionController::class, 'index'])->name('me.sessions.index');
    Route::delete('/me/sessions', [MeSessionController::class, 'destroyOthers'])
        ->middleware('reauth')->name('me.sessions.destroy-others');
    Route::delete('/me/sessions/{session}', [MeSessionController::class, 'destroy'])->name('me.sessions.destroy');
    Route::get('/me/dashboard', MyDashboardController::class)->name('me.dashboard');
    Route::get('/me/history', MyHistoryController::class)->name('me.history');
    Route::get('/me/history/export', MyHistoryExportController::class)
        ->middleware('throttle:history-export')->name('me.history.export');
    Route::get('/me/login-history', LoginHistoryController::class)->name('me.login-history');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread-count');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');
    Route::post('/invitations', [InvitationController::class, 'store'])
        ->middleware('role:SPORTS_MANAGEMENT')->name('invitations.store');

    Route::middleware('role:SPORTS_MANAGEMENT')->prefix('users')->group(function () {
        Route::get('/', [UserAccountController::class, 'index'])->name('users.index');
        Route::get('/{user}', [UserAccountController::class, 'show'])->name('users.show');
        Route::patch('/{user}', [UserAccountController::class, 'update'])->name('users.update');
        Route::post('/{user}/deactivate', [UserAccountController::class, 'deactivate'])->name('users.deactivate');
        Route::post('/{user}/reactivate', [UserAccountController::class, 'reactivate'])->name('users.reactivate');
        Route::get('/{user}/category', UserCategoryController::class)->name('users.category');
    });

    Route::get('/news', [NewsController::class, 'index'])->name('news.index');
    Route::get('/news/{news}', [NewsController::class, 'show'])->name('news.show');
    Route::middleware('role:SPORTS_MANAGEMENT')->group(function () {
        Route::post('/news', [NewsController::class, 'store'])->name('news.store');
        Route::patch('/news/{news}', [NewsController::class, 'update'])->name('news.update');
        Route::post('/news/{news}/publish', [NewsController::class, 'publish'])->name('news.publish');
        Route::post('/news/{news}/unpublish', [NewsController::class, 'unpublish'])->name('news.unpublish');
        Route::post('/news/{news}/archive', [NewsController::class, 'archive'])->name('news.archive');
        Route::post('/news/{news}/republish', [NewsController::class, 'republish'])->name('news.republish');
        Route::delete('/news/{news}', [NewsController::class, 'destroy'])->name('news.destroy');
    });

    Route::get('/competitions', [CompetitionController::class, 'index'])->name('competitions.index');
    Route::get('/competitions/{competition}', [CompetitionController::class, 'show'])->name('competitions.show');
    Route::get('/competitions/{competition}/series', [SeriesController::class, 'index'])->name('series.index');
    Route::get('/series/{series}', [SeriesController::class, 'show'])->name('series.show');
    Route::post('/series/{series}/registrations', [RegistrationController::class, 'store'])->name('registrations.store');
    Route::get('/me/registrations', [RegistrationController::class, 'mine'])->name('me.registrations');
    Route::get('/me/registrations/history', [RegistrationController::class, 'myHistory'])->name('me.registrations.history');
    Route::get('/registrations', [RegistrationController::class, 'index'])->name('registrations.index');
    Route::post('/registrations/{registration}/change', [RegistrationController::class, 'change'])->name('registrations.change');
    Route::post('/registrations/{registration}/cancel', [RegistrationController::class, 'cancel'])->name('registrations.cancel');
    Route::middleware('role:SPORTS_MANAGEMENT')->group(function () {
        Route::post('/competitions/{competition}/series', [SeriesController::class, 'store'])->name('series.store');
        Route::patch('/series/{series}', [SeriesController::class, 'update'])->name('series.update');
        Route::get('/series/{series}/registrations/history', [RegistrationController::class, 'seriesHistory'])->name('series.registrations.history');
        Route::get('/users/{user}/registrations/history', [RegistrationController::class, 'competitorHistory'])->name('users.registrations.history');
        Route::get('/registrations/export', RegistrationExportController::class)
            ->middleware('throttle:registrations-export')->name('registrations.export');
        Route::get('/series/{series}/participants', [AttendanceController::class, 'participants'])->name('series.participants');
        Route::get('/series/{series}/attendance-sheet', [AttendanceController::class, 'sheet'])->name('series.attendance-sheet');
        Route::patch('/registrations/{registration}/attendance', [AttendanceController::class, 'update'])->name('registrations.attendance');
        Route::put('/registrations/{registration}/result', [ResultController::class, 'update'])->name('registrations.result');
        Route::post('/series/{series}/cancel', [SeriesController::class, 'cancel'])->name('series.cancel');
        Route::delete('/series/{series}', [SeriesController::class, 'destroy'])->name('series.destroy');
        Route::post('/competitions', [CompetitionController::class, 'store'])->name('competitions.store');
        Route::patch('/competitions/{competition}', [CompetitionController::class, 'update'])->name('competitions.update');
        Route::post('/competitions/{competition}/status', [CompetitionController::class, 'changeStatus'])->name('competitions.status');
        Route::post('/competitions/{competition}/archive', [CompetitionController::class, 'archive'])->name('competitions.archive');
        Route::post('/competitions/{competition}/unarchive', [CompetitionController::class, 'unarchive'])->name('competitions.unarchive');
        Route::delete('/competitions/{competition}', [CompetitionController::class, 'destroy'])->name('competitions.destroy');
    });

    Route::middleware('role:SPORTS_MANAGEMENT')->group(function () {
        Route::get('/stats', StatsController::class)->name('stats.index');
        Route::get('/seasons/resolve', [SeasonController::class, 'resolve'])->name('seasons.resolve');
        Route::get('/seasons', [SeasonController::class, 'index'])->name('seasons.index');
        Route::post('/seasons', [SeasonController::class, 'store'])->name('seasons.store');
        Route::get('/seasons/{season}', [SeasonController::class, 'show'])->name('seasons.show');
        Route::patch('/seasons/{season}', [SeasonController::class, 'update'])->name('seasons.update');
        Route::get('/seasons/{season}/category-rules', [SeasonCategoryRuleController::class, 'index'])->name('seasons.rules.index');
        Route::post('/seasons/{season}/category-rules', [SeasonCategoryRuleController::class, 'store'])->name('seasons.rules.store');
        Route::patch('/seasons/{season}/category-rules/{rule}', [SeasonCategoryRuleController::class, 'update'])->name('seasons.rules.update');
        Route::delete('/seasons/{season}/category-rules/{rule}', [SeasonCategoryRuleController::class, 'destroy'])->name('seasons.rules.destroy');
        Route::get('/age-categories', [AgeCategoryController::class, 'index'])->name('age-categories.index');
        Route::post('/age-categories', [AgeCategoryController::class, 'store'])->name('age-categories.store');
        Route::patch('/age-categories/{age_category}', [AgeCategoryController::class, 'update'])->name('age-categories.update');
        Route::get('/disciplines', [DisciplineController::class, 'index'])->name('disciplines.index');
        Route::post('/disciplines', [DisciplineController::class, 'store'])->name('disciplines.store');
        Route::get('/disciplines/{discipline}', [DisciplineController::class, 'show'])->name('disciplines.show');
        Route::patch('/disciplines/{discipline}', [DisciplineController::class, 'update'])->name('disciplines.update');
        Route::post('/disciplines/{discipline}/activate', [DisciplineController::class, 'activate'])->name('disciplines.activate');
        Route::post('/disciplines/{discipline}/deactivate', [DisciplineController::class, 'deactivate'])->name('disciplines.deactivate');
        Route::get('/shooting-ranges', [ShootingRangeController::class, 'index'])->name('shooting-ranges.index');
        Route::post('/shooting-ranges', [ShootingRangeController::class, 'store'])->name('shooting-ranges.store');
        Route::get('/shooting-ranges/{shooting_range}', [ShootingRangeController::class, 'show'])->name('shooting-ranges.show');
        Route::patch('/shooting-ranges/{shooting_range}', [ShootingRangeController::class, 'update'])->name('shooting-ranges.update');
        Route::post('/shooting-ranges/{shooting_range}/activate', [ShootingRangeController::class, 'activate'])->name('shooting-ranges.activate');
        Route::post('/shooting-ranges/{shooting_range}/deactivate', [ShootingRangeController::class, 'deactivate'])->name('shooting-ranges.deactivate');
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
        Route::get('/audit-logs/actions', [AuditLogController::class, 'actions'])->name('audit-logs.actions');
        Route::get('/audit-logs/{audit_log}', [AuditLogController::class, 'show'])->name('audit-logs.show');
        Route::get('/email-logs', [EmailLogController::class, 'index'])->name('email-logs.index');
        Route::get('/email-logs/{email_log}', [EmailLogController::class, 'show'])->name('email-logs.show');
        Route::post('/email-logs/{email_log}/retry', [EmailLogController::class, 'retry'])->name('email-logs.retry');
        Route::get('/club-settings', [ClubSettingController::class, 'show'])->name('club-settings.show');
        Route::patch('/club-settings', [ClubSettingController::class, 'update'])->name('club-settings.update');
    });
});
