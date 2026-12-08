<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DownloadController;
use App\Http\Controllers\DownloadEventsController;
use App\Http\Controllers\ProbeController;
use Illuminate\Support\Facades\Route;

Route::get('/login', [LoginController::class, 'show'])->name('login');
Route::post('/login', [LoginController::class, 'store'])->name('login.store');

Route::middleware('access')->group(function (): void {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    // Page minimale, complétée à l'étape 4.2.
    Route::view('/', 'home')->name('home');

    Route::post('/probe', ProbeController::class)->name('probe');

    Route::post('/downloads', [DownloadController::class, 'store'])->name('downloads.store');
    Route::get('/downloads/{download}/events', DownloadEventsController::class)->whereUlid('download')->name('downloads.events');
    Route::post('/downloads/{download}/cancel', [DownloadController::class, 'cancel'])->whereUlid('download')->name('downloads.cancel');
    Route::get('/downloads/{download}/file', [DownloadController::class, 'file'])->whereUlid('download')->name('downloads.file');
});
