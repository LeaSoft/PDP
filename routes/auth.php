<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\Auth\VerifyEmailController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::get('auth/google/redirect', [GoogleAuthController::class, 'redirect'])
        ->name('google.redirect');

    Route::get('auth/google/callback', [GoogleAuthController::class, 'callback'])
        ->middleware('throttle:google-callback')
        ->name('google.callback');
});

// Silent sign-in from Hub's Services page. Outside `guest`: a signed-in user goes to the dashboard.
Route::get('signin/auto', [GoogleAuthController::class, 'silent'])
    ->middleware('throttle:google-silent')
    ->name('google.silent');

// Old bookmarks and reset emails lead to sign-in, even for an existing session.
foreach (['register', 'forgot-password', 'reset-password/{token}', 'user/confirm-password'] as $uri) {
    Route::get($uri, fn () => to_route('login'));
}

foreach (['login', 'register', 'forgot-password', 'reset-password', 'user/confirm-password'] as $uri) {
    Route::post($uri, fn () => abort(404));
}

Route::middleware('auth')->group(function () {
    Route::get('verify-email', EmailVerificationPromptController::class)
        ->name('verification.notice');

    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});
