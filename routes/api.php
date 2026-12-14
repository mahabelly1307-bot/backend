<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AccountRecoveryController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\TechnicianController;
use App\Http\Controllers\Api\DepartmentController;
use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\PriorityController;
use App\Http\Controllers\Api\StatusController;
use App\Http\Controllers\Api\SlaPolicyController;
use App\Http\Controllers\Api\TicketController;
use App\Http\Controllers\Api\CommentController;
use App\Http\Controllers\Api\AttachmentController;
use App\Http\Controllers\Api\RatingController;
use App\Http\Controllers\Api\KnowledgeArticleController;
use App\Http\Controllers\Api\AdministrationController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\NotificationChannelController;
use App\Http\Controllers\Api\TicketReportingController;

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

    Route::middleware('role:admin')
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

        Route::delete('/categories/{category}', [CategoryController::class, 'destroy']);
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
    Route::post('/forgot-password', [AccountRecoveryController::class, 'forgot'])->middleware('throttle:5,1');
    Route::post('/reset-password', [AccountRecoveryController::class, 'reset'])->middleware('throttle:5,1');
    Route::get('/verify-email/{id}/{hash}', [AccountRecoveryController::class, 'verify'])
        ->whereNumber('id')->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/email/resend', [AccountRecoveryController::class, 'resend'])
        ->middleware(['auth:sanctum', 'account.active', 'throttle:3,1']);


    // Routes publiques

    Route::get('/departments', [AuthController::class, 'registrationDepartments'])->middleware('throttle:30,1');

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

    Route::get('/dashboard/statistics', [TicketReportingController::class, 'dashboard']);
    Route::get('/reports/tickets.csv', [TicketReportingController::class, 'csv']);
    Route::get('/reports/tickets.xlsx', [TicketReportingController::class, 'xlsx']);
    Route::get('/reports/tickets.pdf', [TicketReportingController::class, 'pdf']);
    Route::apiResource('knowledge', KnowledgeArticleController::class);
    Route::get('/ratings/statistics', [RatingController::class, 'statistics']);
    Route::get('/ratings', [RatingController::class, 'index']);
    Route::get('/notifications/channels', [NotificationChannelController::class, 'configuration']);
    Route::post('/notifications/push', [NotificationChannelController::class, 'store'])->middleware('throttle:15,1');
    Route::get('/notifications/push/{hash}', [NotificationChannelController::class, 'status'])->where('hash', '[a-f0-9]{64}');
    Route::delete('/notifications/push/{hash}', [NotificationChannelController::class, 'destroy'])->where('hash', '[a-f0-9]{64}');
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::patch('/notifications/read-all', [NotificationController::class, 'readAll']);
    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'read'])->whereUuid('notification');
    Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy'])->whereUuid('notification');

    Route::apiResource('tickets', TicketController::class)
        ->only(['index', 'store', 'show', 'update', 'destroy'])
        ->where(['ticket' => '[0-9]+']);

    Route::prefix('tickets/{ticket}')->name('tickets.')->where(['ticket' => '[0-9]+'])->group(function () {
        Route::apiResource('comments', CommentController::class)
            ->where(['comment' => '[0-9]+']);
        Route::get('attachments', [AttachmentController::class, 'index'])->name('attachments.index');
        Route::post('attachments', [AttachmentController::class, 'store'])->name('attachments.store');
        Route::get('attachments/{attachment}', [AttachmentController::class, 'download'])->whereNumber('attachment')->name('attachments.download');
        Route::delete('attachments/{attachment}', [AttachmentController::class, 'destroy'])->whereNumber('attachment')->name('attachments.destroy');
        Route::get('rating', [RatingController::class, 'show'])->name('rating.show');
        Route::post('rating', [RatingController::class, 'store'])->name('rating.store');
        Route::put('rating', [RatingController::class, 'update'])->name('rating.update');
        Route::get('history', [TicketController::class, 'history'])->name('history');
        Route::patch('contact-phone', [TicketController::class, 'updateContactPhone'])->name('contact-phone');
        Route::patch('priority', [TicketController::class, 'priority'])->name('priority');
        Route::patch('status', [TicketController::class, 'transition'])->name('status');
        Route::put('assignment', [TicketController::class, 'assign'])->name('assignment');
        Route::delete('assignment', [TicketController::class, 'unassign'])->name('unassign');
        Route::get('assignments', [TicketController::class, 'assignments'])->name('assignments');
        Route::patch('cancel', [TicketController::class, 'cancel'])->name('cancel');
        Route::patch('restore', [TicketController::class, 'restore'])->name('restore');
    });

    /*
    |--------------------------------------------------------------------------
    | Administration
    |--------------------------------------------------------------------------
    */

    Route::middleware('role:admin')->group(function () {
        Route::get('/settings', [AdministrationController::class, 'settings']);
        Route::patch('/settings', [AdministrationController::class, 'updateSettings']);
        Route::get('/audit', [AdministrationController::class, 'audit']);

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

        Route::get('/companies', [CompanyController::class, 'index']);
        Route::post('/companies', [CompanyController::class, 'store']);
    });

    Route::middleware('role:admin,company_client')->group(function () {
        Route::get('/companies/{company}', [CompanyController::class, 'show'])->whereNumber('company');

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
        Route::delete('/departments/{department}', [DepartmentController::class, 'destroy']);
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
