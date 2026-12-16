<?php

use App\Http\Controllers\ApiController;
use App\Http\Middleware\ApiRequestSecurity;
use Illuminate\Support\Facades\Route;

Route::view('/', 'app');

Route::prefix('api')->middleware(ApiRequestSecurity::class)->group(function () {
    Route::get('/health', [ApiController::class, 'health']);
    Route::post('/auth/login', [ApiController::class, 'login'])->middleware('throttle:30,15');
    Route::post('/auth/logout', [ApiController::class, 'logout']);
    Route::post('/public/booking', [ApiController::class, 'booking'])->middleware('throttle:30,1');
    Route::options('/public/booking', [ApiController::class, 'bookingOptions']);

    Route::middleware('crm.auth')->group(function () {
        Route::get('/events', [ApiController::class, 'events']);
        Route::get('/me', [ApiController::class, 'me']);

        Route::middleware('crm.superadmin')->group(function () {
            Route::get('/users', [ApiController::class, 'users']);
            Route::post('/users', [ApiController::class, 'createUser']);
            Route::patch('/users/{id}', [ApiController::class, 'updateUser']);
            Route::delete('/users/{id}', [ApiController::class, 'deleteUser']);
            Route::patch('/me/password', [ApiController::class, 'changePassword']);
            Route::get('/audit', [ApiController::class, 'auditLog']);
            Route::post('/audit/export', [ApiController::class, 'auditExport']);
        });

        Route::get('/boards', [ApiController::class, 'boards']);
        Route::post('/boards', [ApiController::class, 'createBoard']);
        Route::patch('/boards/{id}', [ApiController::class, 'updateBoard']);
        Route::delete('/boards/{id}', [ApiController::class, 'deleteBoard'])->middleware('crm.superadmin');
        Route::get('/boards/{id}', [ApiController::class, 'board']);
        Route::post('/boards/{id}/lists', [ApiController::class, 'createList']);
        Route::patch('/lists/{id}', [ApiController::class, 'updateList']);
        Route::delete('/lists/{id}', [ApiController::class, 'archiveList']);
        Route::patch('/lists/{id}/restore', [ApiController::class, 'restoreList']);
        Route::patch('/lists/{id}/move', [ApiController::class, 'moveList']);
        Route::post('/lists/{id}/cards', [ApiController::class, 'createCard']);
        Route::patch('/cards/{id}', [ApiController::class, 'updateCard']);
        Route::delete('/cards/{id}', [ApiController::class, 'archiveCard']);
        Route::patch('/cards/{id}/restore', [ApiController::class, 'restoreCard']);
        Route::patch('/cards/{id}/move', [ApiController::class, 'moveCard']);
        Route::patch('/cards/{id}/transfer-data', [ApiController::class, 'transferCardData']);
        Route::post('/cards/{id}/labels', [ApiController::class, 'createLabel']);
        Route::patch('/labels/{id}', [ApiController::class, 'updateLabel']);
        Route::delete('/labels/{id}', [ApiController::class, 'deleteLabel']);
        Route::get('/cards/{id}/activity', [ApiController::class, 'cardActivity']);
        Route::get('/archive', [ApiController::class, 'archive']);
        Route::get('/archive/{id}', [ApiController::class, 'archivedList']);
    });

    Route::fallback(fn () => response()->json(['error' => 'tidak ditemukan'], 404));
});
