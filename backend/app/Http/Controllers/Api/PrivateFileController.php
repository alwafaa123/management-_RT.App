<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Aspiration;
use App\Models\CashTransaction;
use App\Models\DuesBillSettlement;
use App\Models\DuesPayment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PrivateFileController extends Controller
{
    /**
     * Mengunduh Kwitansi Digital PDF dari private storage.
     * Hanya diizinkan untuk Admin atau Warga pemilik rumah pada tagihan tersebut.
     */
    public function downloadReceipt(Request $request, DuesBillSettlement $settlement): StreamedResponse
    {
        $user = $request->user();
        $settlement->loadMissing('bill');

        if ($user->role !== 'admin' && $settlement->bill->household_id !== $user->household_id) {
            abort(403, 'Anda tidak memiliki akses untuk mengunduh kwitansi milik rumah warga lain.');
        }

        if (!Storage::disk('local')->exists($settlement->receipt_file_path)) {
            abort(404, 'File kwitansi tidak ditemukan di penyimpanan server.');
        }

        $downloadName = 'Kwitansi_' . str_replace(['/', '\\', ' '], '_', $settlement->receipt_number) . '.pdf';

        return Storage::disk('local')->download($settlement->receipt_file_path, $downloadName);
    }

    /**
     * Melihat/mengunduh Bukti Transfer Pembayaran Iuran.
     * Hanya diizinkan untuk Admin atau Warga pemilik rumah yang mengunggah bukti tersebut.
     */
    public function viewPaymentProof(Request $request, DuesPayment $payment): StreamedResponse
    {
        $user = $request->user();
        $payment->loadMissing('bill');

        if ($user->role !== 'admin' && $payment->bill->household_id !== $user->household_id) {
            abort(403, 'Anda tidak memiliki otorisasi untuk melihat bukti transfer warga lain.');
        }

        if (empty($payment->proof_file_path) || !Storage::disk('local')->exists($payment->proof_file_path)) {
            abort(404, 'File bukti pembayaran tidak ditemukan.');
        }

        return Storage::disk('local')->response($payment->proof_file_path, $payment->proof_original_name);
    }

    /**
     * Melihat foto nota/struk transaksi kas RT.
     * Dapat diakses oleh Admin dan seluruh Warga yang telah terverifikasi (active) demi transparansi kas.
     * Namun khusus transaksi yang berasal dari bukti transfer pribadi warga (dues_payment), hanya Admin & pemilik rumah yang boleh membuka bukti transfernya.
     */
    public function viewCashAttachment(Request $request, CashTransaction $cashTransaction): StreamedResponse
    {
        $user = $request->user();

        if (empty($cashTransaction->attachment_file_path)) {
            abort(404, 'Transaksi ini tidak memiliki lampiran nota/bukti.');
        }

        if ($cashTransaction->source_type === 'dues_payment' && $user->role !== 'admin') {
            $cashTransaction->loadMissing('settlement.bill');
            if ($cashTransaction->settlement?->bill?->household_id !== $user->household_id) {
                abort(403, 'Bukti transfer pribadi warga hanya dapat diakses oleh Admin dan warga bersangkutan.');
            }
        }

        if (!Storage::disk('local')->exists($cashTransaction->attachment_file_path)) {
            abort(404, 'File nota transaksi tidak ditemukan di server.');
        }

        return Storage::disk('local')->response(
            $cashTransaction->attachment_file_path,
            $cashTransaction->attachment_original_name ?? basename($cashTransaction->attachment_file_path)
        );
    }

    /**
     * Melihat foto pendukung laporan aspirasi masyarakat (terbuka bagi seluruh warga terverifikasi & Admin).
     */
    public function viewAspirationPhoto(Aspiration $aspiration): StreamedResponse
    {
        if (empty($aspiration->photo_file_path) || !Storage::disk('local')->exists($aspiration->photo_file_path)) {
            abort(404, 'Foto pendukung aspirasi tidak ditemukan.');
        }

        return Storage::disk('local')->response(
            $aspiration->photo_file_path,
            $aspiration->photo_original_name ?? basename($aspiration->photo_file_path)
        );
    }
}
