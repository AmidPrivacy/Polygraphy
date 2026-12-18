<?php

use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Api\AssetController;
use App\Http\Controllers\Api\DesignController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Middleware\ResolveSessionToken;
use Illuminate\Support\Facades\Route;

Route::middleware(ResolveSessionToken::class)->group(function () {
    Route::get('products', [ProductController::class, 'index']);

    Route::get('assets', [AssetController::class, 'index']);
    Route::post('assets', [AssetController::class, 'store'])->middleware('throttle:30,1');
    Route::delete('assets/{assetCode}', [AssetController::class, 'destroy']);

    Route::post('designs', [DesignController::class, 'store'])->middleware('throttle:30,1');
    Route::get('designs/{design}', [DesignController::class, 'show']);

    // Signed-in accounts only (2 attempts each). The editor uses the web session,
    // so the route runs the web middleware (session, CSRF) before auth: guests get 401.
    Route::post('designs/generate-ai', [DesignController::class, 'generateAi'])
        ->middleware(['web', 'auth', 'throttle:10,1']);
    Route::post('designs/{design}/extract-html', [DesignController::class, 'extractHtmlLayout'])
        ->middleware(['web', 'auth', 'throttle:30,1']);
    Route::put('designs/{design}/local', [DesignController::class, 'saveLocal'])->middleware('throttle:120,1');

    Route::post('orders', [OrderController::class, 'store'])->middleware('throttle:10,1');
});

// Admin JSON API. Admins sign in with the web session, so these routes run the
// web middleware (session, CSRF) before the same checks as the /admin pages.
Route::middleware(['web', 'auth', 'verified', 'can:admin'])->prefix('admin')->name('api.admin.')->group(function () {
    Route::get('users', [UserController::class, 'index'])->name('users.index');
    Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::patch('users/{user}/role', [UserController::class, 'updateRole'])->name('users.role');
    Route::post('users/{user}/ai-attempts', [UserController::class, 'addAiAttempts'])->name('users.ai-attempts');
    Route::post('users/{user}/reset-ai-attempts', [UserController::class, 'resetAiAttempts'])->name('users.reset-ai-attempts');
});
