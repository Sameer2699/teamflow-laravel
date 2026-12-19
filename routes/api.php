
<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\TaskController;
use App\Http\Controllers\Api\TaskCommentController;
use App\Http\Controllers\Api\TaskActivityController;
use App\Http\Controllers\Api\NotificationController;

// Public routes
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// Protected routes
Route::middleware('auth:sanctum')->group(function () {

    // Authentication
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    // Projects
    Route::get('/projects', [ProjectController::class, 'index']);
    Route::post('/projects', [ProjectController::class, 'store']);

    Route::get('/projects/{project}', [ProjectController::class, 'show']);
    Route::put('/projects/{project}', [ProjectController::class, 'update']);
    Route::patch('/projects/{project}', [ProjectController::class, 'update']);
    Route::delete('/projects/{project}', [ProjectController::class, 'destroy']);

    // Project members
    Route::get('/projects/{project}/members', [ProjectController::class, 'members']);
    Route::post('/projects/{project}/members', [ProjectController::class, 'addMember']);
    Route::patch('/projects/{project}/members/{user}', [ProjectController::class, 'updateMemberRole']);
    Route::delete('/projects/{project}/members/{user}', [ProjectController::class, 'removeMember']);

    // Tasks
    Route::post('/projects/{project}/tasks', [TaskController::class, 'store']);
    Route::get('/projects/{project}/tasks', [TaskController::class, 'index']);
    Route::patch('/projects/{project}/tasks/{task}', [TaskController::class, 'update']);
    Route::patch('/projects/{project}/tasks/{task}/status', [TaskController::class, 'updateStatus']);
    Route::delete('/projects/{project}/tasks/{task}', [TaskController::class, 'destroy']);
    // Task comments
Route::get(
    '/projects/{project}/tasks/{task}/comments',
    [TaskCommentController::class, 'index']
);

Route::post(
    '/projects/{project}/tasks/{task}/comments',
    [TaskCommentController::class, 'store']
);

Route::put(
    '/projects/{project}/tasks/{task}/comments/{comment}',
    [TaskCommentController::class, 'update']
);

Route::delete(
    '/projects/{project}/tasks/{task}/comments/{comment}',
    [TaskCommentController::class, 'destroy']
);
Route::get(
    '/projects/{project}/tasks/{task}/activities',
    [TaskActivityController::class, 'index']
);
Route::get(
    '/projects/{project}/activities',
    [TaskActivityController::class, 'projectActivities']
);

// Notifications
Route::get('/notifications', [NotificationController::class, 'index']);
Route::patch('/notifications/read-all', [NotificationController::class, 'markAllAsRead']);
Route::patch('/notifications/{id}/read', [NotificationController::class, 'markAsRead']);
});
