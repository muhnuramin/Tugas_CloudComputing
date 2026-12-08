<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ProfileController;

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/telegram-link', [ProfileController::class, 'createTelegramLink'])
        ->middleware('throttle:6,1')
        ->name('profile.telegram-link.create');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});