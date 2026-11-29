<?php

use App\Http\Controllers\AdminScoreController;
use App\Http\Controllers\AdminSessionController;
use App\Http\Controllers\AdminStudentAccessController;
use App\Http\Controllers\ScoreController;
use Illuminate\Support\Facades\Route;

Route::get('/', [ScoreController::class, 'show'])->name('scores.show');
Route::post('/', [ScoreController::class, 'lookup'])->middleware('throttle:8,1')->name('scores.lookup');

Route::prefix('admin')->group(function (): void {
    Route::middleware('guest')->group(function (): void {
        Route::get('login', [AdminSessionController::class, 'create'])->name('login');
        Route::post('login', [AdminSessionController::class, 'store'])->middleware('throttle:admin-login')->name('admin.login');
    });

    Route::middleware(['auth', 'can:manage-scores'])->name('admin.')->group(function (): void {
        Route::get('/', [AdminScoreController::class, 'index'])->name('index');
        Route::post('logout', [AdminSessionController::class, 'destroy'])->name('logout');
        Route::post('scores/search', [AdminScoreController::class, 'search'])->name('scores.search');
        Route::post('scores/access', [AdminStudentAccessController::class, 'issue'])->name('scores.access.issue');
        Route::post('scores/{score}/access', [AdminStudentAccessController::class, 'rotate'])->name('scores.access.rotate');
        Route::resource('scores', AdminScoreController::class)->except('index', 'show');
    });
});
