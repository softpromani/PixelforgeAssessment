<?php

use App\Http\Controllers\AdminReportController;
use App\Http\Controllers\CreditsController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\StudioController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('studio');
    }

    return Inertia::render('Welcome');
})->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', fn () => redirect()->route('studio'))->name('dashboard');

    Route::get('studio', [StudioController::class, 'index'])->name('studio');
    Route::post('generations', [StudioController::class, 'store'])->name('generations.store');
    Route::get('generations/status', [StudioController::class, 'status'])->name('generations.status');

    Route::get('history', [HistoryController::class, 'index'])->name('history');

    Route::get('credits', [CreditsController::class, 'index'])->name('credits');
    Route::post('credits', [CreditsController::class, 'store'])->name('credits.store');
});

Route::middleware(['auth', 'verified', 'admin'])->group(function () {
    Route::get('admin/report', [AdminReportController::class, 'index'])->name('admin.report');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
