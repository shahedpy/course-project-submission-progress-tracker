<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CourseController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DeadlineController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\ProjectDocumentController;
use App\Http\Controllers\Api\UserController;
use App\Http\Middleware\EnsurePasswordChanged;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function (): void {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
});

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/change-password', [AuthController::class, 'changePassword']);

    Route::middleware(EnsurePasswordChanged::class)->group(function (): void {
        Route::get('/dashboard', [DashboardController::class, 'show']);
        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword']);

        Route::get('/courses', [CourseController::class, 'index']);
        Route::post('/courses', [CourseController::class, 'store']);
        Route::put('/courses/{course}', [CourseController::class, 'update']);
        Route::put('/courses/{course}/users/{user}', [CourseController::class, 'assign']);
        Route::put('/courses/{course}/members', [CourseController::class, 'assignMembers']);

        Route::get('/projects', [ProjectController::class, 'index']);
        Route::post('/projects', [ProjectController::class, 'store']);
        Route::get('/projects/{project}', [ProjectController::class, 'show']);
        Route::put('/projects/{project}', [ProjectController::class, 'update']);
        Route::post('/projects/{project}/submissions', [ProjectController::class, 'submit']);
        Route::post('/projects/{project}/reports', [ProjectController::class, 'report']);
        Route::post('/projects/{project}/review', [ProjectController::class, 'review']);
        Route::get('/submissions/{submission}/file', [ProjectController::class, 'download']);
        Route::post('/projects/{project}/document-requirements', [ProjectDocumentController::class, 'storeRequirement']);
        Route::post('/project-document-requirements/{requirement}/submissions', [ProjectDocumentController::class, 'submit']);
        Route::get('/project-document-requirements/{requirement}/example', [ProjectDocumentController::class, 'downloadExample']);
        Route::post('/project-document-submissions/{submission}/review', [ProjectDocumentController::class, 'review']);
        Route::get('/project-document-submissions/{submission}/file', [ProjectDocumentController::class, 'downloadSubmission']);

        Route::get('/deadlines', [DeadlineController::class, 'index']);
        Route::post('/deadlines', [DeadlineController::class, 'store']);
        Route::put('/deadlines/{deadline}', [DeadlineController::class, 'update']);
    });
});
