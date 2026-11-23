<?php

use App\Http\Controllers\Api\Admin\InvitationCodeController;
use App\Http\Controllers\Api\Admin\ResidentController;
use App\Http\Controllers\Api\AuthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes - Tahap 3.3: Autentikasi, Otorisasi & Manajemen Warga
|--------------------------------------------------------------------------
| Catatan Konfigurasi pada bootstrap/app.php (Laravel 11):
| Daftarkan alias middleware berikut di dalam ->withMiddleware():
| $middleware->alias([
|     'active.account' => \App\Http\Middleware\EnsureAccountIsActive::class,
|     'role' => \App\Http\Middleware\RoleMiddleware::class,
| ]);
*/

// 1. Endpoint Publik (Tanpa Login)
Route::prefix('auth')->group(function () {
    Route::post('/verify-invitation', [AuthController::class, 'verifyInvitationCode']);
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

// 2. Endpoint Terproteksi (Wajib Login Sanctum & Akun Berstatus Active)
Route::middleware(['auth:sanctum', 'active.account'])->group(function () {

    // Profil & Logout (Admin & Warga)
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    // 3. Modul Khusus Admin (Ketua RT & Bendahara)
    Route::prefix('admin')->middleware(['role:admin'])->group(function () {

        // Manajemen Kode Undangan RT
        Route::get('/invitation-codes', [InvitationCodeController::class, 'index']);
        Route::post('/invitation-codes', [InvitationCodeController::class, 'store']);
        Route::patch('/invitation-codes/{invitationCode}/toggle', [InvitationCodeController::class, 'toggleStatus']);

        // Manajemen & Verifikasi Warga
        Route::get('/residents', [ResidentController::class, 'index']);
        Route::get('/residents/{user}', [ResidentController::class, 'show']);
        Route::patch('/residents/{user}/approve', [ResidentController::class, 'approve']);
        Route::patch('/residents/{user}/reject', [ResidentController::class, 'reject']);
        Route::patch('/residents/{user}/status', [ResidentController::class, 'updateStatus']);
    });
});
