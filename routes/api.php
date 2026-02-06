<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AvailabilityController;
use App\Http\Controllers\Api\ChatbotController;
use App\Http\Controllers\Api\ReservationsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Public routes (no authentication required)
|
*/

Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

/*
|--------------------------------------------------------------------------
| Protected routes (Bearer token required)
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->group(function () {

    // Auth management
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    // Mews API endpoints
    Route::prefix('mews')->group(function () {
        Route::get('/availability', AvailabilityController::class)
            ->middleware('throttle:availability');

        Route::get('/reservations', ReservationsController::class)
            ->middleware('throttle:api');
    });

    // Chatbot (Bonus)
    Route::post('/chatbot/message', ChatbotController::class)
        ->middleware('throttle:api');
});
