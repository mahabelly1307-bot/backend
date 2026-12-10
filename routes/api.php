<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;

// Route de vérification

Route::get('/test', function () {
    return response()->json([
        'success' => true,
        'application' => 'SupportDesk',
        'message' => 'API Laravel opérationnelle.',
    ]);
});

// Authentification

Route::prefix('auth')->group(function () {

    // Routes publiques

    Route::post('/register', [
        AuthController::class,
        'register'
    ])->middleware('throttle:register');

    Route::post('/login', [
        AuthController::class,
        'login'
    ])->middleware('throttle:login');

    // Routes protégées

    Route::middleware([
        'auth:sanctum',
        'account.active',
    ])->group(function () {

        Route::get('/me', [
            AuthController::class,
            'me'
        ]);

        Route::put('/profile', [
            AuthController::class,
            'updateProfile'
        ]);

        Route::put('/password', [
            AuthController::class,
            'changePassword'
        ]);

        Route::post('/logout', [
            AuthController::class,
            'logout'
        ]);

        Route::post('/logout-all', [
            AuthController::class,
            'logoutAll'
        ]);
    });
});