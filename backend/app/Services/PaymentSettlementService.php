<?php

namespace App\Services;

use App\Models\DuesBill;
use App\Models\DuesBillSettlement;
use App\Models\DuesPayment;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentSettlementService
{
    public function __construct(
        protected ReceiptPdfService $receiptPdfService,
        protected CashBookService $cashBookService
    ) {}

    /**
     * Menyetujui pembayaran iuran warga secara ATOMIK dengan Pessimistic Locking (lockForUpdate).
     * Menegakkan aturan bisnis MVP:
     * 1. Wajib Full Payment & Exact Amount (paid_amount === bill.amount).
     * 2. Satu tagihan hanya boleh memiliki tepat 1 settlement (dues_bill_settlements).
     * 3. Otomatis menerbitkan kwitansi PDF dan 1 pemasukan kas (cash_transactions).
     */
    public function approvePayment(DuesPayment $payment, User $admin, ?Request $request = null): array
    {
        return DB::transaction(function () use ($payment, $admin, $request) {
            // 1. Kunci baris pembayaran & baris tagihan untuk mencegah concurrent double-approval oleh 2 Admin
            $lockedPayment = DuesPayment::with('submitter')
                ->where('id', $payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedBill = DuesBill::with(['duesType', 'household'])
                ->where('id', $lockedPayment->dues_bill_id)
                ->lockForUpdate()
                ->firstOrFail();

            // 2. Validasi status pembayaran & status tagihan
            if ($lockedPayment->verification_status !== 'pending') {
                throw ValidationException::withMessages([
                    'verification_status' => ["Pembayaran ini sudah diproses sebelumnya dengan status: {$lockedPayment->verification_status}."],
                ]);
            }

            if ($lockedBill->status === 'paid' || DuesBillSettlement::where('dues_bill_id', $lockedBill->id)->exists()) {
                throw ValidationException::withMessages([
                    'dues_bill_id' => ['Tagihan ini sudah berstatus LUNAS (paid) dan telah memiliki kwitansi penyelesaian.'],
                ]);
            }

            // 3. PENEGAKAN KEPUTUSAN BISNIS FINAL MVP:
            // Pembayaran wajib Full Payment & Exact Amount (tidak boleh kurang atau lebih dari nominal tagihan)
            if (bccomp((string) $lockedPayment->paid_amount, (string) $lockedBill->amount, 2) !== 0) {
                $billFormatted = 'Rp ' . number_format((float) $lockedBill->amount, 0, ',', '.');
                $paidFormatted = 'Rp ' . number_format((float) $lockedPayment->paid_amount, 0, ',', '.');

                throw ValidationException::withMessages([
                    'paid_amount' => [
                        "Kebijakan Full & Exact Payment: Nominal pembayaran ({$paidFormatted}) tidak sama persis dengan nominal tagihan ({$billFormatted}). Admin tidak dapat menyetujui pembayaran yang kurang atau berlebih. Silakan tolak pembayaran ini agar warga mengunggah klarifikasi/perbaikan."
                    ],
                ]);
            }

            $now = now();

            // 4. Update status pembayaran menjadi 'approved'
            $lockedPayment->update([
                'verification_status' => 'approved',
                'verified_by' => $admin->id,
                'verified_at' => $now,
                'rejection_reason' => null,
            ]);

            // 5. Terbitkan file Kwitansi Digital PDF & simpan ke tabel dues_bill_settlements
            $receiptData = $this->receiptPdfService->generateAndStoreReceipt($lockedBill, $lockedPayment, $admin);

            $settlement = DuesBillSettlement::create([
                'dues_bill_id' => $lockedBill->id,
                'dues_payment_id' => $lockedPayment->id,
                'receipt_number' => $receiptData['receipt_number'],
                'receipt_file_path' => $receiptData['receipt_file_path'],
                'receipt_issued_at' => $receiptData['receipt_issued_at'],
            ]);

            // 6. Update status tagihan menjadi 'paid'
            $lockedBill->update([
                'status' => 'paid',
                'paid_at' => $now,
            ]);

            // 7. Buat otomatis 1 transaksi pemasukan pada Buku Kas (cash_transactions)
            $cashTransaction = $this->cashBookService->recordAutomaticDuesIncome($settlement, $admin);

            // 8. Kirim notifikasi ke warga pembayar
            Notification::create([
                'user_id' => $lockedPayment->submitted_by,
                'type' => 'payment_approved',
                'title' => 'Pembayaran Iuran Disetujui & Kwitansi Terbit',
                'message' => "Pembayaran Anda untuk tagihan {$lockedBill->bill_number} sebesar Rp " . number_format((float) $lockedPayment->paid_amount, 0, ',', '.') . " telah disetujui. Nomor Kwitansi: {$settlement->receipt_number}.",
                'reference_type' => 'dues_payment',
                'reference_id' => $lockedPayment->id,
                'is_read' => false,
                'created_at' => $now,
            ]);

            // 9. Catat Audit Log
            AuditLogService::record(
                action: 'payment.approved',
                auditableType: 'dues_payments',
                auditableId: $lockedPayment->id,
                description: "Admin menyetujui pembayaran tagihan {$lockedBill->bill_number} (Kwitansi: {$settlement->receipt_number}) dan mencatat pemasukan kas otomatis {$cashTransaction->reference_number}.",
                oldValues: ['verification_status' => 'pending', 'bill_status' => 'pending_verification'],
                newValues: [
                    'verification_status' => 'approved',
                    'bill_status' => 'paid',
                    'settlement_id' => $settlement->id,
                    'receipt_number' => $settlement->receipt_number,
                    'cash_transaction_id' => $cashTransaction->id,
                ],
                actorUserId: $admin->id,
                request: $request
            );

            return [
                'payment' => $lockedPayment->fresh(['verifier:id,name,admin_title']),
                'bill' => $lockedBill->fresh(),
                'settlement' => $settlement,
                'cash_transaction' => $cashTransaction,
            ];
        });
    }

    /**
     * Menolak pembayaran iuran warga dengan alasan wajib.
     * Mengembalikan status tagihan ke 'unpaid' (atau 'overdue' jika melewati due_date)
     * agar warga dapat mengunggah ulang bukti perbaikan (percobaan attempt berikutnya).
     */
    public function rejectPayment(DuesPayment $payment, User $admin, string $rejectionReason, ?Request $request = null): array
    {
        return DB::transaction(function () use ($payment, $admin, $rejectionReason, $request) {
            $lockedPayment = DuesPayment::where('id', $payment->id)->lockForUpdate()->firstOrFail();
            $lockedBill = DuesBill::where('id', $lockedPayment->dues_bill_id)->lockForUpdate()->firstOrFail();

            if ($lockedPayment->verification_status !== 'pending') {
                throw ValidationException::withMessages([
                    'verification_status' => ["Pembayaran ini sudah diproses sebelumnya ({$lockedPayment->verification_status})."],
                ]);
            }

            $now = now();

            $lockedPayment->update([
                'verification_status' => 'rejected',
                'verified_by' => $admin->id,
                'verified_at' => $now,
                'rejection_reason' => trim($rejectionReason),
            ]);

            // Tentukan status tagihan setelah bukti ditolak
            $revertedBillStatus = $lockedBill->due_date->isPast() ? 'overdue' : 'unpaid';
            $lockedBill->update([
                'status' => $revertedBillStatus,
            ]);

            Notification::create([
                'user_id' => $lockedPayment->submitted_by,
                'type' => 'payment_rejected',
                'title' => 'Bukti Pembayaran Iuran Ditolak',
                'message' => "Bukti pembayaran untuk tagihan {$lockedBill->bill_number} ditolak oleh Admin. Alasan: {$rejectionReason}. Silakan unggah ulang bukti pembayaran yang sesuai.",
                'reference_type' => 'dues_bill',
                'reference_id' => $lockedBill->id,
                'is_read' => false,
                'created_at' => $now,
            ]);

            AuditLogService::record(
                action: 'payment.rejected',
                auditableType: 'dues_payments',
                auditableId: $lockedPayment->id,
                description: "Admin menolak pembayaran tagihan {$lockedBill->bill_number}. Alasan: {$rejectionReason}",
                oldValues: ['verification_status' => 'pending'],
                newValues: [
                    'verification_status' => 'rejected',
                    'rejection_reason' => $rejectionReason,
                    'bill_status' => $revertedBillStatus,
                ],
                actorUserId: $admin->id,
                request: $request
            );

            return [
                'payment' => $lockedPayment->fresh(['verifier:id,name,admin_title']),
                'bill' => $lockedBill->fresh(),
            ];
        });
    }
}
