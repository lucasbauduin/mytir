<?php

use App\Http\Controllers\Api\V1\AccountActivationController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\InvitationController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\PasswordResetController;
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
    Route::post('/forgot-password', [PasswordResetController::class, 'forgot'])
        ->middleware('throttle:password-reset')->name('auth.forgot-password');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])
        ->middleware('throttle:password-reset')->name('auth.reset-password');
});

Route::middleware(['auth:sanctum', 'session.policy'])->group(function () {
    Route::get('/me', MeController::class)->name('me');
    Route::post('/invitations', [InvitationController::class, 'store'])
        ->middleware('role:SPORTS_MANAGEMENT')->name('invitations.store');
});
