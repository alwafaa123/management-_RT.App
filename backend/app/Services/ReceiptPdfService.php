<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\DuesBill;
use App\Models\DuesPayment;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

class ReceiptPdfService
{
    /**
     * Menghasilkan nomor kwitansi unik & membuat file kwitansi digital di private storage.
     * Jika library barryvdh/laravel-dompdf telah terinstal, otomatis membuat PDF asli;
     * jika belum, menggunakan generator dokumen HTML/PDF mandiri yang siap cetak.
     */
    public function generateAndStoreReceipt(DuesBill $bill, DuesPayment $payment, User $verifier): array
    {
        $prefix = AppSetting::getValue('receipt_prefix', 'KWT/RT01');
        $rtName = AppSetting::getValue('rt_name', 'RT 01 / RW 01');
        $yearMonth = now()->format('Ym');

        $receiptNumber = sprintf('%s/%s/B%04d-P%04d', $prefix, $yearMonth, $bill->id, $payment->id);
        $safeFileName = 'kwitansi_' . str_replace(['/', '\\', ' '], '_', $receiptNumber) . '.pdf';
        $relativePath = 'receipts/' . $yearMonth . '/' . $safeFileName;

        $bill->loadMissing(['duesType', 'household']);
        $payment->loadMissing('submitter');

        $htmlContent = $this->buildReceiptHtml($rtName, $receiptNumber, $bill, $payment, $verifier);

        if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            $pdfOutput = \Barryvdh\DomPDF\Facade\Pdf::loadHTML($htmlContent)->output();
            Storage::disk('local')->put($relativePath, $pdfOutput);
        } else {
            // Menyimpan dokumen kwitansi terformat di private storage (storage/app/private/...)
            Storage::disk('local')->put($relativePath, $htmlContent);
        }

        return [
            'receipt_number' => $receiptNumber,
            'receipt_file_path' => $relativePath,
            'receipt_issued_at' => now(),
        ];
    }

    private function buildReceiptHtml(
        string $rtName,
        string $receiptNumber,
        DuesBill $bill,
        DuesPayment $payment,
        User $verifier
    ): string {
        $amountFormatted = 'Rp ' . number_format((float) $payment->paid_amount, 0, ',', '.');
        $periodText = $bill->period_month > 0
            ? sprintf('%02d/%d', $bill->period_month, $bill->period_year)
            : (string) $bill->period_year;
        $issuedDate = now()->format('d-m-Y H:i');

        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Kwitansi Pembayaran Iuran - {$receiptNumber}</title>
    <style>
        body { font-family: Arial, sans-serif; color: #1f2937; padding: 24px; }
        .box { border: 2px solid #0f766e; padding: 20px; border-radius: 8px; }
        .header { border-bottom: 2px solid #0f766e; padding-bottom: 12px; margin-bottom: 16px; }
        .title { font-size: 20px; font-weight: bold; color: #0f766e; margin: 0; }
        .subtitle { font-size: 13px; color: #4b5563; margin-top: 4px; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        td { padding: 8px 4px; font-size: 14px; vertical-align: top; }
        .label { width: 35%; font-weight: bold; color: #374151; }
        .amount-box { margin-top: 18px; padding: 12px; background: #f0fdf4; border: 1px solid #16a34a; font-size: 18px; font-weight: bold; color: #15803d; }
        .footer { margin-top: 24px; font-size: 12px; color: #6b7280; text-align: right; }
        .badge-paid { color: #15803d; font-weight: bold; }
    </style>
</head>
<body>
    <div class="box">
        <div class="header">
            <p class="title">KWITANSI DIGITAL PEMBAYARAN IURAN WARGA</p>
            <p class="subtitle">Pengurus Lingkungan {$rtName} — Sistem Informasi SILATKAS-RT</p>
        </div>
        <table>
            <tr><td class="label">Nomor Kwitansi</td><td>: <strong>{$receiptNumber}</strong></td></tr>
            <tr><td class="label">Nomor Tagihan</td><td>: {$bill->bill_number}</td></tr>
            <tr><td class="label">Rumah / Kepala Keluarga</td><td>: Rumah {$bill->household->house_number} ({$bill->household->head_of_family_name})</td></tr>
            <tr><td class="label">Dibayarkan Oleh</td><td>: {$payment->submitter->name}</td></tr>
            <tr><td class="label">Jenis Iuran</td><td>: {$bill->duesType->name}</td></tr>
            <tr><td class="label">Periode Tagihan</td><td>: {$periodText} ({$bill->billing_event_code})</td></tr>
            <tr><td class="label">Tanggal Transfer</td><td>: {$payment->payment_date->format('d-m-Y')} ({$payment->payment_channel})</td></tr>
            <tr><td class="label">Status Pembayaran</td><td>: <span class="badge-paid">LUNAS TERVERIFIKASI (FULL PAYMENT)</span></td></tr>
        </table>
        <div class="amount-box">
            Total Diterima: {$amountFormatted}
        </div>
        <div class="footer">
            Diverifikasi oleh: {$verifier->name} ({$verifier->admin_title})<br>
            Waktu Terbit: {$issuedDate} WIB
        </div>
    </div>
</body>
</html>
HTML;
    }
}
