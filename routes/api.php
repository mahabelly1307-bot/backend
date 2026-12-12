<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\TechnicianController;
use App\Http\Controllers\Api\DepartmentController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\PriorityController;
use App\Http\Controllers\Api\StatusController;
use App\Http\Controllers\Api\SlaPolicyController;

/*
|--------------------------------------------------------------------------
| Test API
|--------------------------------------------------------------------------
*/

Route::get('/test', function () {
    return response()->json([
        'success' => true,
        'application' => 'SupportDesk',
        'message' => 'API Laravel opérationnelle.',
    ]);
});

/*
|--------------------------------------------------------------------------
| Catégories, priorités, statuts et SLA
|--------------------------------------------------------------------------
*/

Route::middleware([
    'auth:sanctum',
    'account.active',
])->group(function () {

    // Consultation des catégories

    Route::get('/categories', [
        CategoryController::class,
        'index'
    ]);

    Route::get('/categories/{category}', [
        CategoryController::class,
        'show'
    ]);

    // Consultation des priorités

    Route::get('/priorities', [
        PriorityController::class,
        'index'
    ]);

    Route::get('/priorities/{priority}', [
        PriorityController::class,
        'show'
    ]);

    // Consultation des statuts

    Route::get('/statuses', [
        StatusController::class,
        'index'
    ]);

    Route::get('/statuses/{status}', [
        StatusController::class,
        'show'
    ]);

    // Administration des catégories

    Route::middleware('role:admin,manager')
        ->group(function () {

        Route::post('/categories', [
            CategoryController::class,
            'store'
        ]);

        Route::put('/categories/{category}', [
            CategoryController::class,
            'update'
        ]);

        Route::patch('/categories/{category}/status', [
            CategoryController::class,
            'updateStatus'
        ]);
    });

    // Consultation des SLA

    Route::middleware('role:admin,manager,technician')
        ->group(function () {

        Route::get('/sla-policies', [
            SlaPolicyController::class,
            'index'
        ]);

        Route::get('/sla-policies/{slaPolicy}', [
            SlaPolicyController::class,
            'show'
        ]);
    });

    // Configuration administrateur

    Route::middleware('role:admin')
        ->group(function () {

        Route::put('/priorities/{priority}', [
            PriorityController::class,
            'update'
        ]);

        Route::put('/statuses/{status}', [
            StatusController::class,
            'update'
        ]);

        Route::put('/sla-policies/{slaPolicy}', [
            SlaPolicyController::class,
            'update'
        ]);
    });
});
/*
|--------------------------------------------------------------------------
| Authentification
|--------------------------------------------------------------------------
*/

Route::prefix('auth')->group(function () {

    // Routes publiques

    Route::post('/register', [
        AuthController::class,
        'register'
    ]);

    Route::post('/login', [
        AuthController::class,
        'login'
    ]);

    // Routes protégées

    Route::middleware([
        'auth:sanctum',
        'account.active',
    ])->group(function () {

        Route::get('/me', [
            AuthController::class,
            'me'
        ]);

        Route::post('/logout', [
            AuthController::class,
            'logout'
        ]);

        Route::post('/logout-all', [
            AuthController::class,
            'logoutAll'
        ]);

        Route::put('/profile', [
            AuthController::class,
            'updateProfile'
        ]);

        Route::put('/password', [
            AuthController::class,
            'changePassword'
        ]);
    });
});

// FIN DU GROUPE AUTH

/*
|--------------------------------------------------------------------------
| Routes métier protégées
|--------------------------------------------------------------------------
*/

Route::middleware([
    'auth:sanctum',
    'account.active',
])->group(function () {

    /*
    |--------------------------------------------------------------------------
    | Administration
    |--------------------------------------------------------------------------
    */

    Route::middleware('role:admin')->group(function () {

        // Rôles

        Route::get('/roles', [
            UserController::class,
            'roles'
        ]);

        // Statistiques et archives

        Route::get('/users/statistics', [
            UserController::class,
            'statistics'
        ]);

        Route::get('/users/archived', [
            UserController::class,
            'archived'
        ]);

        Route::patch('/users/{id}/restore', [
            UserController::class,
            'restore'
        ])->whereNumber('id');

        // Gestion des comptes

        Route::patch('/users/{user}/role', [
            UserController::class,
            'changeRole'
        ]);

        Route::patch('/users/{user}/status', [
            UserController::class,
            'updateStatus'
        ]);

        Route::put('/users/{user}/specialties', [
            UserController::class,
            'updateSpecialties'
        ]);

        Route::put('/users/{user}/reset-password', [
            UserController::class,
            'resetPassword'
        ]);

        Route::apiResource(
            'users',
            UserController::class
        );

        // Gestion des départements

        Route::post('/departments', [
            DepartmentController::class,
            'store'
        ]);

        Route::put('/departments/{department}', [
            DepartmentController::class,
            'update'
        ]);

        Route::patch('/departments/{department}/status', [
            DepartmentController::class,
            'updateStatus'
        ]);
    });

    /*
    |--------------------------------------------------------------------------
    | Techniciens
    |--------------------------------------------------------------------------
    */

    Route::get('/technicians', [
        TechnicianController::class,
        'index'
    ])->middleware('role:admin,manager');

    Route::get('/technicians/{id}', [
        TechnicianController::class,
        'show'
    ])->whereNumber('id')
      ->middleware('role:admin,manager,technician');

    /*
    |--------------------------------------------------------------------------
    | Départements
    |--------------------------------------------------------------------------
    */

    Route::get('/departments', [
        DepartmentController::class,
        'index'
    ]);
});

/*
|--------------------------------------------------------------------------
| Routes de test des permissions
|--------------------------------------------------------------------------
*/

if (app()->environment('local', 'testing')) {

    Route::middleware([
        'auth:sanctum',
        'account.active',
    ])->prefix('permissions')->group(function () {

        Route::get('/admin', function () {
            return response()->json([
                'message' => 'Bienvenue Administrateur',
            ]);
        })->middleware('role:admin');

        Route::get('/manager', function () {
            return response()->json([
                'message' => 'Bienvenue Responsable',
            ]);
        })->middleware('role:manager');

        Route::get('/technician', function () {
            return response()->json([
                'message' => 'Bienvenue Technicien',
            ]);
        })->middleware('role:technician');

        Route::get('/client', function () {
            return response()->json([
                'message' => 'Bienvenue Client',
            ]);
        })->middleware('role:client');

        Route::get('/management', function () {
            return response()->json([
                'message' => 'Accès à la gestion autorisé',
            ]);
        })->middleware('role:admin,manager');
    });
}