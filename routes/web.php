<?php

use App\Http\Controllers\AdminReportController;
use App\Http\Controllers\GenerationController;
use App\Http\Controllers\PixelforgeWebhookController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

// Public Pixelforge Webhook Endpoint (Excluded from CSRF in bootstrap/app.php)
Route::post('/webhooks/pixelforge', PixelforgeWebhookController::class)->name('webhooks.pixelforge');
Route::get('/webhooks/pixelforge', function () {
    return response()->json([
        'status' => 'active',
        'service' => 'Pixelforge Webhook Receiver',
        'method' => 'POST',
        'message' => 'Endpoint is operational and listening for incoming Pixelforge webhook events.'
    ]);
});

// Landing Route: Redirect to generations if logged in, otherwise show landing
Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('generations.index');
    }
    return redirect()->route('login');
});

Route::get('/dashboard', function () {
    return redirect()->route('generations.index');
})->middleware(['auth'])->name('dashboard');

// Authenticated Application Routes
Route::middleware(['auth'])->group(function () {
    // Generations Studio & History
    Route::get('/generations', [GenerationController::class, 'index'])->name('generations.index');
    Route::post('/generations', [GenerationController::class, 'store'])->name('generations.store');
    Route::get('/generations/{generation}/status', [GenerationController::class, 'checkStatus'])->name('generations.status');

    // Credit Balance (Stretch Goal)
    Route::post('/credits/buy', [GenerationController::class, 'buyCredits'])->name('credits.buy');

    // Admin Reconciliation Report (Stretch Goal)
    Route::get('/admin/report', [AdminReportController::class, 'index'])->name('admin.report');

    // Profile
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
