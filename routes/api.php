<?php

use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\AdminUserController;
use App\Http\Controllers\Api\V1\TrashController;
use App\Http\Controllers\Api\V1\TwoFactorController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\CommentController;
use App\Http\Controllers\Api\V1\FollowController;
use App\Http\Controllers\Api\V1\ModerationController;
use App\Http\Controllers\Api\V1\PostController;
use App\Http\Controllers\Api\V1\ReaderController;
use App\Http\Controllers\Api\V1\TagController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Auth Public
    Route::post('/auth/forgot-password', [AccountController::class, 'forgotPassword'])->middleware('throttle:3,1');
    Route::post('/auth/reset-password', [AccountController::class, 'resetPassword'])->middleware('throttle:6,1');
    Route::get('/auth/email/verify/{id}/{hash}', [AccountController::class, 'verifyEmail'])
        ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::get('/auth/email/change/{id}/{hash}', [AccountController::class, 'confirmEmailChange'])
        ->middleware(['signed', 'throttle:6,1'])->name('email.change.confirm');
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:6,1');
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:6,1');

    // Public Resources
    Route::get('/posts', [PostController::class, 'index']);
    Route::get('/posts/slug/{slug}', [PostController::class, 'show']);
    Route::get('/categories', [CategoryController::class, 'index']);
    Route::get('/categories/{category}', [CategoryController::class, 'show']);
    Route::get('/tags', [TagController::class, 'index']);
    Route::get('/tags/{tag}', [TagController::class, 'show']);
    Route::get('/posts/{post}/comments', [CommentController::class, 'index']);

    // Protected Routes
    Route::middleware(['auth:sanctum', \App\Http\Middleware\EnsureNotBanned::class, \App\Http\Middleware\EnsureVerified::class])->group(function () {
        Route::post('/auth/email/resend', [AccountController::class, 'resendVerification'])->middleware('throttle:3,1');
        Route::put('/auth/password', [AccountController::class, 'changePassword'])->middleware('throttle:6,1');
        Route::get('/auth/me/export', [AccountController::class, 'export'])->middleware('throttle:3,1');
        Route::delete('/auth/me', [AccountController::class, 'destroy'])->middleware('throttle:6,1');
        Route::post('/auth/email/change', [AccountController::class, 'requestEmailChange'])->middleware('throttle:3,1');
        Route::post('/auth/2fa/setup', [TwoFactorController::class, 'setup'])->middleware('throttle:6,1');
        Route::post('/auth/2fa/confirm', [TwoFactorController::class, 'confirm'])->middleware('throttle:6,1');
        Route::delete('/auth/2fa', [TwoFactorController::class, 'disable'])->middleware('throttle:6,1');
        Route::get('/admin/users', [AdminUserController::class, 'index']);
        Route::put('/admin/users/{user}/role', [AdminUserController::class, 'updateRole']);
        Route::get('/trash/{type}', [TrashController::class, 'index'])->whereIn('type', ['posts', 'comments', 'categories', 'tags']);
        Route::post('/trash/{type}/{id}/restore', [TrashController::class, 'restore'])
            ->whereIn('type', ['posts', 'comments', 'categories', 'tags'])->whereNumber('id');
        Route::get('/admin/logs', [AccountController::class, 'adminLogs']);
        Route::put('/auth/me', [ReaderController::class, 'updateProfile']);
        Route::get('/bookmarks', [ReaderController::class, 'bookmarks']);
        Route::post('/posts/{post}/bookmark', [ReaderController::class, 'toggleBookmark']);
        Route::get('/posts/{post}/revisions', [ReaderController::class, 'revisions']);
        Route::get('/notifications', [ReaderController::class, 'notifications']);
        Route::post('/notifications/{id}/read', [ReaderController::class, 'readNotification']);

        Route::post('/posts/{post}/report', [ModerationController::class, 'reportPost']);
        Route::post('/comments/{comment}/report', [ModerationController::class, 'reportComment']);
        Route::get('/reports', [ModerationController::class, 'index']);
        Route::post('/reports/{report}/resolve', [ModerationController::class, 'resolve']);
        Route::post('/users/{user}/ban', [ModerationController::class, 'ban']);
        Route::post('/users/{user}/unban', [ModerationController::class, 'unban']);

        // Auth Me & Logout
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        // Posts
        Route::get('/posts/drafts', [PostController::class, 'drafts']);
        Route::post('/posts', [PostController::class, 'store']);
        Route::put('/posts/{post}', [PostController::class, 'update']);
        Route::delete('/posts/{post}', [PostController::class, 'destroy']);

        // Categories
        Route::post('/categories', [CategoryController::class, 'store']);
        Route::put('/categories/{category}', [CategoryController::class, 'update']);
        Route::delete('/categories/{category}', [CategoryController::class, 'destroy']);

        // Tags
        Route::post('/tags', [TagController::class, 'store']);
        Route::put('/tags/{tag}', [TagController::class, 'update']);
        Route::delete('/tags/{tag}', [TagController::class, 'destroy']);

        // Comments
        Route::post('/comments', [CommentController::class, 'store']);
        Route::put('/comments/{comment}', [CommentController::class, 'update']);
        Route::delete('/comments/{comment}', [CommentController::class, 'destroy']);
        Route::post('/comments/{comment}/approve', [CommentController::class, 'approve']);
        Route::post('/comments/{comment}/reject', [CommentController::class, 'reject']);

        // Interactions (Likes & Follows)
        Route::post('/posts/{post}/like', [FollowController::class, 'likePost']);
        Route::post('/comments/{comment}/like', [FollowController::class, 'likeComment']);
        Route::post('/categories/{category}/follow', [FollowController::class, 'followCategory']);
        Route::post('/users/{user}/follow', [FollowController::class, 'followUser']);
    });
});
