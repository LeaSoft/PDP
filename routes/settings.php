<?php

use App\Http\Controllers\Settings\ProfileController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('settings', [ProfileController::class, 'edit'])->name('settings.edit');
    Route::patch('settings', [ProfileController::class, 'update'])->name('settings.update');
    Route::delete('settings', [ProfileController::class, 'destroy'])->name('settings.destroy');

    // Old settings pages now live on the single settings page
    Route::get('settings/profile', fn () => to_route('settings.edit'));
    Route::get('settings/password', fn () => to_route('settings.edit'));
    Route::get('settings/appearance', fn () => to_route('settings.edit'));
});
