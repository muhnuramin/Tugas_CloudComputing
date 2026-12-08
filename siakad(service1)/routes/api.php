<?php

use App\Http\Controllers\Api\ConfirmTelegramLinkController;
use App\Http\Middleware\AuthenticateTelegramGateway;
use Illuminate\Support\Facades\Route;

Route::post('/internal/telegram/confirm-link', ConfirmTelegramLinkController::class)
    ->middleware(AuthenticateTelegramGateway::class);
