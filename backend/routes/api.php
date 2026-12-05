<?php

use App\Http\Controllers\Api\Admin\AspirationManagementController;
use App\Http\Controllers\Api\Admin\CashTransactionController;
use App\Http\Controllers\Api\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Api\Admin\DuesBillController;
use App\Http\Controllers\Api\Admin\DuesTypeController;
use App\Http\Controllers\Api\Admin\InvitationCodeController;
use App\Http\Controllers\Api\Admin\PaymentVerificationController;
use App\Http\Controllers\Api\Admin\ResidentController;
use App\Http\Controllers\Api\Admin\SettingController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PrivateFileController;
use App\Http\Controllers\Api\Warga\AspirationController as WargaAspirationController;
use App\Http\Controllers\Api\Warga\CashTransparencyController;
use App\Http\Controllers\Api\Warga\DashboardController as WargaDashboardController;
use App\Http\Controllers\Api\Warga\DuesPaymentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| MASTER API ROUTES — SILATKAS-RT (Complete Backend Phase 3)
|--------------------------------------------------------------------------
*/

// 1. Endpoint Publik (Sebelum Login)
Route::prefix('auth')->group(function () {
    Route::post('/verify-invitation', [AuthController::class, 'verifyInvitationCode']);
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

// 2. Endpoint Terproteksi (Wajib Token Sanctum & Akun Berstatus 'active')
Route::middleware(['auth:sanctum', 'active.account'])->group(function () {

    // A. Profil & Sesi
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    // B. Notifikasi In-App (Admin & Warga)
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markAsRead']);
    Route::patch('/notifications/read-all', [NotificationController::class, 'markAllAsRead']);

    // C. Protected Private File Endpoints (Kwitansi PDF, Bukti Transfer, Nota Kas, Foto Aspirasi)
    Route::prefix('files')->group(function () {
        Route::get('/receipts/{settlement}', [PrivateFileController::class, 'downloadReceipt']);
        Route::get('/payment-proofs/{payment}', [PrivateFileController::class, 'viewPaymentProof']);
        Route::get('/cash-attachments/{cashTransaction}', [PrivateFileController::class, 'viewCashAttachment']);
        Route::get('/aspiration-photos/{aspiration}', [PrivateFileController::class, 'viewAspirationPhoto']);
    });

    // D. Modul Khusus Admin (Ketua RT & Bendahara)
    Route::prefix('admin')->middleware(['role:admin'])->group(function () {
        // 1. Dashboard Admin
        Route::get('/dashboard', [AdminDashboardController::class, 'index']);

        // 2. Manajemen Kode Undangan & Warga
        Route::get('/invitation-codes', [InvitationCodeController::class, 'index']);
        Route::post('/invitation-codes', [InvitationCodeController::class, 'store']);
        Route::patch('/invitation-codes/{invitationCode}/toggle', [InvitationCodeController::class, 'toggleStatus']);

        Route::get('/residents', [ResidentController::class, 'index']);
        Route::get('/residents/{user}', [ResidentController::class, 'show']);
        Route::patch('/residents/{user}/approve', [ResidentController::class, 'approve']);
        Route::patch('/residents/{user}/reject', [ResidentController::class, 'reject']);
        Route::patch('/residents/{user}/status', [ResidentController::class, 'updateStatus']);

        // 3. Manajemen Jenis Iuran & Tagihan
        Route::get('/dues-types', [DuesTypeController::class, 'index']);
        Route::post('/dues-types', [DuesTypeController::class, 'store']);
        Route::put('/dues-types/{duesType}', [DuesTypeController::class, 'update']);

        Route::get('/dues-bills', [DuesBillController::class, 'index']);
        Route::post('/dues-bills/manual', [DuesBillController::class, 'storeManualBills']);
        Route::post('/dues-bills/trigger-auto', [DuesBillController::class, 'triggerAutoGenerate']);

        // 4. Verifikasi Pembayaran Iuran Warga
        Route::get('/payment-verifications', [PaymentVerificationController::class, 'index']);
        Route::patch('/payment-verifications/{payment}/approve', [PaymentVerificationController::class, 'approve']);
        Route::patch('/payment-verifications/{payment}/reject', [PaymentVerificationController::class, 'reject']);

        // 5. Manajemen Buku Kas RT
        Route::get('/cash-transactions/trash', [CashTransactionController::class, 'trash']);
        Route::get('/cash-transactions', [CashTransactionController::class, 'index']);
        Route::post('/cash-transactions', [CashTransactionController::class, 'store']);
        Route::patch('/cash-transactions/{cashTransactionId}/void', [CashTransactionController::class, 'voidTransaction']);
        Route::delete('/cash-transactions/{cashTransaction}', [CashTransactionController::class, 'destroy']);
        Route::patch('/cash-transactions/{cashTransactionId}/restore', [CashTransactionController::class, 'restore']);

        // 6. Manajemen Aspirasi Masyarakat
        Route::get('/aspirations', [AspirationManagementController::class, 'index']);
        Route::patch('/aspirations/{aspiration}/status', [AspirationManagementController::class, 'updateStatus']);

        // 7. Pengaturan Aplikasi & Rekening RT
        Route::get('/settings', [SettingController::class, 'index']);
        Route::put('/settings', [SettingController::class, 'updateBatch']);
    });

    // E. Modul Khusus Warga Terverifikasi
    Route::prefix('warga')->middleware(['role:warga'])->group(function () {
        // 1. Dashboard Warga
        Route::get('/dashboard', [WargaDashboardController::class, 'index']);

        // 2. Tagihan & Pembayaran Iuran
        Route::get('/bills', [DuesPaymentController::class, 'myBills']);
        Route::post('/bills/{duesBill}/pay', [DuesPaymentController::class, 'submitPayment']);

        // 3. Transparansi Kas RT
        Route::get('/cash-transparency', [CashTransparencyController::class, 'index']);

        // 4. Layanan Aspirasi & Pengaduan Warga
        Route::get('/aspiration-categories', [WargaAspirationController::class, 'categories']);
        Route::get('/aspirations', [WargaAspirationController::class, 'index']);
        Route::get('/aspirations/{aspiration}', [WargaAspirationController::class, 'show']);
        Route::post('/aspirations', [WargaAspirationController::class, 'store']);
    });
});
