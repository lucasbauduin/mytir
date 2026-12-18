<?php

use App\Http\Controllers\Api\V1\AccountActivationController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\InvitationController;
use App\Http\Controllers\Api\V1\LoginHistoryController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MeSessionController;
use App\Http\Controllers\Api\V1\PasswordResetController;
use App\Http\Controllers\Api\V1\ProfileSecurityController;
use App\Http\Controllers\Api\V1\UserAccountController;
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

Route::middleware(['auth:sanctum', 'session.policy'])->group(function () {
    Route::get('/me', MeController::class)->name('me');
    Route::patch('/me', [MeController::class, 'update'])->name('me.update');
    Route::post('/me/password', [ProfileSecurityController::class, 'changePassword'])->name('me.password');
    Route::post('/me/email-change', [ProfileSecurityController::class, 'requestEmailChange'])
        ->middleware('reauth')->name('me.email-change');
    Route::get('/me/sessions', [MeSessionController::class, 'index'])->name('me.sessions.index');
    Route::delete('/me/sessions', [MeSessionController::class, 'destroyOthers'])
        ->middleware('reauth')->name('me.sessions.destroy-others');
    Route::delete('/me/sessions/{session}', [MeSessionController::class, 'destroy'])->name('me.sessions.destroy');
    Route::get('/me/login-history', LoginHistoryController::class)->name('me.login-history');
    Route::post('/invitations', [InvitationController::class, 'store'])
        ->middleware('role:SPORTS_MANAGEMENT')->name('invitations.store');

    Route::middleware('role:SPORTS_MANAGEMENT')->prefix('users')->group(function () {
        Route::get('/', [UserAccountController::class, 'index'])->name('users.index');
        Route::get('/{user}', [UserAccountController::class, 'show'])->name('users.show');
        Route::patch('/{user}', [UserAccountController::class, 'update'])->name('users.update');
        Route::post('/{user}/deactivate', [UserAccountController::class, 'deactivate'])->name('users.deactivate');
        Route::post('/{user}/reactivate', [UserAccountController::class, 'reactivate'])->name('users.reactivate');
    });
});
