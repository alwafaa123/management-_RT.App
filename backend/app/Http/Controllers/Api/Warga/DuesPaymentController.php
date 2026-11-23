<?php

namespace App\Http\Controllers\Api\Warga;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\DuesBill;
use App\Models\DuesPayment;
use App\Models\Notification;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DuesPaymentController extends Controller
{
    /**
     * Menampilkan daftar tagihan milik rumah warga yang sedang login beserta info rekening tujuan RT.
     */
    public function myBills(Request $request): JsonResponse
    {
        $user = $request->user();

        $bills = DuesBill::with([
            'duesType:id,name,description,billing_cycle',
            'payments' => function ($q) {
                $q->select('id', 'dues_bill_id', 'attempt_number', 'paid_amount', 'payment_date', 'payment_channel', 'verification_status', 'rejection_reason', 'verified_at', 'created_at');
            },
            'settlement:id,dues_bill_id,dues_payment_id,receipt_number,receipt_issued_at',
        ])
            ->where('household_id', $user->household_id)
            ->orderByRaw("FIELD(status, 'overdue', 'unpaid', 'pending_verification', 'paid', 'waived')")
            ->orderByDesc('period_year')
            ->orderByDesc('period_month')
            ->paginate($request->integer('per_page', 15));

        return response()->json([
            'status' => 'success',
            'payment_instruction' => [
                'bank_name' => AppSetting::getValue('bank_name', 'Bank BRI'),
                'bank_account_number' => AppSetting::getValue('bank_account_number', '-'),
                'bank_account_holder' => AppSetting::getValue('bank_account_holder', 'Kas RT'),
                'policy_note' => 'Wajib melakukan transfer sesuai nominal tagihan secara tepat (Full & Exact Payment).',
            ],
            'data' => $bills,
        ]);
    }

    /**
     * Mengunggah bukti transfer pembayaran iuran oleh Warga.
     * Menegakkan aturan bisnis MVP:
     * - Nominal transfer (paid_amount) WAJIB sama persis dengan nominal tagihan (bill.amount).
     * - Mendukung unggah ulang (attempt_number + 1) apabila bukti sebelumnya ditolak (rejected).
     */
    public function submitPayment(Request $request, DuesBill $duesBill): JsonResponse
    {
        $user = $request->user();

        // Pastikan tagihan tersebut adalah milik rumah warga yang sedang login
        if ($duesBill->household_id !== $user->household_id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak berhak mengakses atau membayar tagihan milik rumah lain.',
            ], 403);
        }

        $validated = $request->validate([
            'paid_amount' => ['required', 'numeric', 'min:100'],
            'payment_date' => ['required', 'date', 'before_or_equal:today'],
            'payment_channel' => ['required', 'string', 'max:100'],
            'sender_account_name' => ['required', 'string', 'max:150'],
            'proof_file' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        // PENEGAKAN ATURAN BISNIS MVP: Full Payment & Exact Amount sejak tahap unggah bukti
        if (bccomp((string) $validated['paid_amount'], (string) $duesBill->amount, 2) !== 0) {
            $expectedFormatted = 'Rp ' . number_format((float) $duesBill->amount, 0, ',', '.');
            return response()->json([
                'status' => 'error',
                'message' => "Nominal pembayaran harus tepat sebesar {$expectedFormatted} (Full Payment). Pembayaran sebagian (cicilan) atau nominal berlebih tidak diperkenankan.",
            ], 422);
        }

        return DB::transaction(function () use ($request, $user, $duesBill, $validated) {
            $lockedBill = DuesBill::where('id', $duesBill->id)->lockForUpdate()->firstOrFail();

            if ($lockedBill->status === 'paid') {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Tagihan ini sudah lunas.',
                ], 422);
            }

            // Cek apakah masih ada bukti berstatus 'pending' untuk tagihan ini
            $hasPendingAttempt = DuesPayment::where('dues_bill_id', $lockedBill->id)
                ->where('verification_status', 'pending')
                ->exists();

            if ($hasPendingAttempt || $lockedBill->status === 'pending_verification') {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Bukti pembayaran Anda sebelumnya masih menunggu verifikasi Admin. Anda baru dapat mengunggah ulang apabila bukti sebelumnya ditolak.',
                ], 422);
            }

            $lastAttempt = (int) DuesPayment::where('dues_bill_id', $lockedBill->id)->max('attempt_number');
            $nextAttempt = $lastAttempt + 1;

            $file = $request->file('proof_file');
            $yearMonth = now()->format('Ym');
            $storedPath = $file->store("payment_proofs/{$yearMonth}", 'local');

            $payment = DuesPayment::create([
                'dues_bill_id' => $lockedBill->id,
                'submitted_by' => $user->id,
                'attempt_number' => $nextAttempt,
                'paid_amount' => $lockedBill->amount,
                'payment_date' => $validated['payment_date'],
                'payment_channel' => trim($validated['payment_channel']),
                'sender_account_name' => trim($validated['sender_account_name']),
                'proof_file_path' => $storedPath,
                'proof_original_name' => $file->getClientOriginalName(),
                'proof_mime_type' => $file->getClientMimeType(),
                'proof_file_size' => $file->getSize(),
                'verification_status' => 'pending',
            ]);

            $lockedBill->update([
                'status' => 'pending_verification',
            ]);

            // Beri notifikasi ke semua Admin aktif
            $admins = User::where('role', 'admin')->where('account_status', 'active')->get();
            foreach ($admins as $admin) {
                Notification::create([
                    'user_id' => $admin->id,
                    'type' => 'payment_submitted',
                    'title' => 'Bukti Pembayaran Iuran Menunggu Verifikasi',
                    'message' => "Warga {$user->name} mengunggah bukti pembayaran untuk tagihan {$lockedBill->bill_number} (Percobaan ke-{$nextAttempt}).",
                    'reference_type' => 'dues_payment',
                    'reference_id' => $payment->id,
                    'is_read' => false,
                    'created_at' => now(),
                ]);
            }

            AuditLogService::record(
                action: 'payment.submitted',
                auditableType: 'dues_payments',
                auditableId: $payment->id,
                description: "Warga {$user->name} mengunggah bukti transfer tagihan {$lockedBill->bill_number} (Percobaan #{$nextAttempt}).",
                newValues: [
                    'dues_bill_id' => $lockedBill->id,
                    'attempt_number' => $nextAttempt,
                    'paid_amount' => $payment->paid_amount,
                    'verification_status' => 'pending',
                ],
                actorUserId: $user->id,
                request: $request
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Bukti pembayaran berhasil diunggah dan sedang menunggu verifikasi Pengurus RT.',
                'data' => $payment,
            ], 201);
        });
    }
}
