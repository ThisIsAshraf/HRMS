<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\MfaController;
use App\Http\Controllers\Auth\SsoController;
use App\Http\Controllers\Dashboard\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('dashboard'));

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');

    Route::get('/auth/sso/{provider}/redirect', [SsoController::class, 'redirect'])->name('sso.redirect');
    Route::get('/auth/sso/{provider}/callback', [SsoController::class, 'callback'])->name('sso.callback');

    Route::get('/auth/mfa/challenge', [MfaController::class, 'showChallenge'])->name('mfa.challenge');
    Route::post('/auth/mfa/challenge', [MfaController::class, 'verifyChallenge'])->name('mfa.verify');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/auth/mfa/setup', [MfaController::class, 'showSetup'])->name('mfa.setup');
    Route::post('/auth/mfa/setup', [MfaController::class, 'confirmSetup'])->name('mfa.confirm');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/organization/legal-entities/{uuid}', [DashboardController::class, 'showLegalEntity'])
        ->name('organization.legal-entities.show');
});
