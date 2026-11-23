<?php

use App\Http\Controllers\Api\Admin\CashTransactionController;
use App\Http\Controllers\Api\Admin\DuesBillController;
use App\Http\Controllers\Api\Admin\DuesTypeController;
use App\Http\Controllers\Api\Admin\PaymentVerificationController;
use App\Http\Controllers\Api\Warga\CashTransparencyController;
use App\Http\Controllers\Api\Warga\DuesPaymentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes - Tahap 3.4: Core Keuangan (Iuran, Pembayaran, Settlement & Kas)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'active.account'])->group(function () {

    // A. Modul Keuangan Admin (Ketua RT & Bendahara)
    Route::prefix('admin')->middleware(['role:admin'])->group(function () {

        // 1. Master Jenis Iuran
        Route::get('/dues-types', [DuesTypeController::class, 'index']);
        Route::post('/dues-types', [DuesTypeController::class, 'store']);
        Route::put('/dues-types/{duesType}', [DuesTypeController::class, 'update']);

        // 2. Manajemen Tagihan Iuran (Manual & Trigger Otomatis)
        Route::get('/dues-bills', [DuesBillController::class, 'index']);
        Route::post('/dues-bills/manual', [DuesBillController::class, 'storeManualBills']);
        Route::post('/dues-bills/trigger-auto', [DuesBillController::class, 'triggerAutoGenerate']);

        // 3. Verifikasi Pembayaran Iuran Warga (Approve Atomik & Reject)
        Route::get('/payment-verifications', [PaymentVerificationController::class, 'index']);
        Route::patch('/payment-verifications/{payment}/approve', [PaymentVerificationController::class, 'approve']);
        Route::patch('/payment-verifications/{payment}/reject', [PaymentVerificationController::class, 'reject']);

        // 4. Buku Kas RT (Pemasukan Manual, Pengeluaran Wajib Bukti, & Void)
        Route::get('/cash-transactions', [CashTransactionController::class, 'index']);
        Route::post('/cash-transactions', [CashTransactionController::class, 'store']);
        Route::patch('/cash-transactions/{cashTransaction}/void', [CashTransactionController::class, 'voidTransaction']);
    });

    // B. Modul Keuangan Warga Terverifikasi
    Route::prefix('warga')->middleware(['role:warga'])->group(function () {

        // 1. Tagihan Saya & Unggah Bukti Pembayaran (Full & Exact Amount)
        Route::get('/bills', [DuesPaymentController::class, 'myBills']);
        Route::post('/bills/{duesBill}/pay', [DuesPaymentController::class, 'submitPayment']);

        // 2. Transparansi Kas RT & Laporan Bulanan
        Route::get('/cash-transparency', [CashTransparencyController::class, 'index']);
    });
});
