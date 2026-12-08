<?php

use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegistrationController;
use App\Http\Controllers\Auth\ResetPasswordController;
use Illuminate\Support\Facades\Route;

Route::post('/login/start', [LoginController::class, 'start'])->name('login.start');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])
        ->middleware('throttle:login')->name('login.store');

    Route::get('/forgot-password', [ForgotPasswordController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'store'])
        ->middleware('throttle:6,1')->name('password.email');
    Route::get('/forgot-password/verify', [ForgotPasswordController::class, 'verifyForm'])->name('password.code');
    Route::post('/forgot-password/verify', [ForgotPasswordController::class, 'verifyCode'])
        ->middleware('throttle:10,1')->name('password.code.verify');

    Route::get('/reset-password', [ResetPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [ResetPasswordController::class, 'store'])
        ->middleware('throttle:6,1')->name('password.update');

    Route::get('/sign-up', [RegistrationController::class, 'create'])->name('registration.create');
    Route::post('/sign-up/check', [RegistrationController::class, 'check'])
        ->middleware('throttle:6,1')->name('registration.check');
    Route::post('/sign-up', [RegistrationController::class, 'store'])
        ->middleware('throttle:6,1')->name('registration.store');
});

Route::match(['get', 'post'], '/sign-up/verify/{user}/{token}', [RegistrationController::class, 'verify'])
    ->middleware(['signed', 'throttle:10,1'])
    ->name('registration.verify');

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');
