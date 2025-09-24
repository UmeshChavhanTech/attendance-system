<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AdminController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware(['auth'])->group(function () {
    // Attendance routes
    Route::get('/dashboard', function () {
        return view('dashboard');
    })->name('dashboard');

    Route::prefix('attendance')->group(function () {
        Route::get('/nonce', [AttendanceController::class, 'nonce']);
        Route::post('/clock-in', [AttendanceController::class, 'clockIn']);
        Route::post('/clock-out', [AttendanceController::class, 'clockOut']);
        Route::get('/status', [AttendanceController::class, 'status']);
        Route::get('/history', [AttendanceController::class, 'history']);
    });

    // Admin routes
    Route::middleware(['admin'])->prefix('admin')->group(function () {
        Route::get('/attendance', [AdminController::class, 'index'])->name('admin.attendance');
        Route::get('/attendance/export', [AttendanceController::class, 'export'])->name('admin.attendance.export');
    });
});

// Serve attendance images with protection
Route::get('/storage/attendance/{filename}', function ($filename) {
    $path = 'attendance/' . $filename;
    
    if (!Storage::disk('public')->exists($path)) {
        abort(404);
    }

    // Add authentication check if needed
    if (!auth()->check()) {
        abort(403);
    }

    $file = Storage::disk('public')->get($path);
    $type = Storage::disk('public')->mimeType($path);

    return response($file, 200)->header('Content-Type', $type);
})->middleware('auth')->name('attendance.image');

require __DIR__.'/auth.php';