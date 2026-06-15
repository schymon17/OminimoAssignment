<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CommentController;
use App\Http\Controllers\Api\PostController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\TagController;
use Illuminate\Support\Facades\Route;

Route::post('register', [AuthController::class, 'register']);
Route::post('login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('logout', [AuthController::class, 'logout']);

    Route::apiResource('posts', PostController::class);
    Route::put('posts/{post}/tags', [PostController::class, 'syncTags']);

    Route::apiResource('comments', CommentController::class);
    Route::post('comments/{comment}/flag', [CommentController::class, 'flag']);
    Route::delete('comments/{comment}/flag', [CommentController::class, 'unflag']);

    Route::get('tags', [TagController::class, 'index']);

    Route::get('reports/posts', [ReportController::class, 'posts']);
    Route::get('reports/comments', [ReportController::class, 'comments']);
    Route::get('reports/posts/export', [ReportController::class, 'exportPosts']);
    Route::get('reports/comments/export', [ReportController::class, 'exportComments']);
    Route::get('reports/analytics', [ReportController::class, 'analytics']);
});
