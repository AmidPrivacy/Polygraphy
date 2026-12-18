<?php

use App\Http\Controllers\Admin\MetricsController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\TemplateController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Dev\MockDesignController;
use App\Http\Controllers\HomeController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

// Dev: Load mock designs from mock-api-responses.json (local only)
if (app()->isLocal()) {
    Route::get('/dev/mock/{key}', [MockDesignController::class, 'create'])->name('dev.mock.create');
}

// Guests can design; the API identifies them by the X-Session-Token header.
Route::inertia('editor', 'editor')->name('editor');

// AI generation needs an account. From the editor's sign-up modal a guest comes here
// (via=register|login); the editor URL is remembered as "intended", so after
// registration or login Fortify brings them back to their design.
Route::get('editor/continue', function (Request $request) {
    $return = (string) $request->query('return', '');
    // Only back into the editor: never an outside or arbitrary URL.
    $target = preg_match('#^/editor(\?[^\s]*)?$#', $return) === 1 ? $return : '/editor';

    if ($request->user() === null) {
        redirect()->setIntendedUrl(url($target));

        return redirect()->route($request->query('via') === 'register' ? 'register' : 'login');
    }

    return redirect($target);
})->name('editor.continue');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
});

Route::middleware(['auth', 'verified', 'can:admin'])->prefix('admin')->name('admin.')->group(function () {
    // /admin is the print-shop entry point: the overview lives on the dashboard.
    Route::redirect('/', '/dashboard')->name('home');
    Route::get('metrics', MetricsController::class)->name('metrics');

    Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
    Route::post('orders/{order}/confirm', [OrderController::class, 'confirm'])->name('orders.confirm');
    Route::post('orders/{order}/mark-paid', [OrderController::class, 'markPaid'])->name('orders.mark-paid');
    Route::post('orders/{order}/undo-payment', [OrderController::class, 'undoPayment'])->name('orders.undo-payment');
    Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
    Route::post('orders/{order}/reopen', [OrderController::class, 'reopen'])->name('orders.reopen');
    Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::get('orders/{order}/events', [OrderController::class, 'events'])->name('orders.events');
    Route::post('orders/{order}/payment-status', [OrderController::class, 'updatePaymentStatus'])->name('orders.payment-status');
    Route::post('orders/{order}/status', [OrderController::class, 'updateStatus'])->name('orders.status');
    Route::get('orders/{order}/print-file', [OrderController::class, 'downloadPrintFile'])->name('orders.print-file');

    Route::get('users', [UserController::class, 'index'])->name('users.index');
    Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::patch('users/{user}/role', [UserController::class, 'updateRole'])->name('users.role');
    Route::post('users/{user}/ai-attempts', [UserController::class, 'addAiAttempts'])->name('users.ai-attempts');
    Route::post('users/{user}/reset-ai-attempts', [UserController::class, 'resetAiAttempts'])->name('users.reset-ai-attempts');

    Route::get('templates', [TemplateController::class, 'index'])->name('templates.index');
    Route::get('templates/{design}', [TemplateController::class, 'show'])->name('templates.show');
    Route::get('templates/{design}/preview', [TemplateController::class, 'preview'])->name('templates.preview');
    Route::post('templates/{design}/approve', [TemplateController::class, 'approve'])->name('templates.approve');
});

require __DIR__.'/settings.php';
