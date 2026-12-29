<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AssigneeController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ProposalActivityController;
use App\Http\Controllers\Api\V1\ProposalController;
use App\Http\Controllers\Api\V1\ProposalTransitionController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('/auth/login', [AuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        Route::get('/assignees', [AssigneeController::class, 'index']);

        Route::get('/proposals', [ProposalController::class, 'index']);
        Route::post('/proposals', [ProposalController::class, 'store']);
        Route::get('/proposals/{proposal}', [ProposalController::class, 'show']);
        Route::patch('/proposals/{proposal}', [ProposalController::class, 'update']);
        Route::delete('/proposals/{proposal}', [ProposalController::class, 'destroy']);
        Route::post('/proposals/{proposal}/transitions', [ProposalTransitionController::class, 'store']);
        Route::get('/proposals/{proposal}/activities', [ProposalActivityController::class, 'index']);
    });
});
