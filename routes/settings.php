<?php

use App\Http\Controllers\Settings\BrandController;
use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\Settings\TwoFactorController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware('auth')->group(function (): void {
    Route::redirect('settings', 'settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('settings/password', [PasswordController::class, 'update'])->name('password.update');

    Route::get('settings/security', [SecurityController::class, 'edit'])->name('security.edit');
    Route::delete('settings/security/sessions', [SecurityController::class, 'destroyOtherSessions'])
        ->middleware('throttle:6,1')
        ->name('security.sessions.destroy');

    Route::middleware('throttle:6,1')->group(function (): void {
        Route::post('settings/security/two-factor', [TwoFactorController::class, 'enable'])->name('two-factor.enable');
        Route::post('settings/security/two-factor/confirm', [TwoFactorController::class, 'confirm'])->name('two-factor.confirm');
        Route::delete('settings/security/two-factor/setup', [TwoFactorController::class, 'cancel'])->name('two-factor.cancel');
        Route::post('settings/security/two-factor/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])->name('two-factor.recovery-codes');
        Route::delete('settings/security/two-factor', [TwoFactorController::class, 'disable'])->name('two-factor.disable');
    });

    Route::get('settings/appearance', fn () => Inertia::render('settings/appearance'))->name('appearance');

    // The client's logo in the panel and on the login screen: super admins only (checked in the controller)
    Route::get('settings/brand', [BrandController::class, 'edit'])->name('brand.edit');
    Route::post('settings/brand', [BrandController::class, 'update'])->name('brand.update');
});
