<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\DuesPayment;
use App\Services\PaymentSettlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentVerificationController extends Controller
{
    public function __construct(
        protected PaymentSettlementService $settlementService
    ) {}

    /**
     * Menampilkan daftar bukti transfer warga (default diurutkan dari yang menunggu verifikasi).
     */
    public function index(Request $request): JsonResponse
    {
        $query = DuesPayment::with([
            'bill.duesType:id,name',
            'bill.household:id,house_number,head_of_family_name',
            'submitter:id,name,phone_number',
            'verifier:id,name,admin_title',
            'settlement:id,dues_payment_id,receipt_number,receipt_issued_at',
        ]);

        if ($request->filled('verification_status')) {
            $query->where('verification_status', $request->string('verification_status'));
        }

        $payments = $query->orderByRaw("FIELD(verification_status, 'pending', 'approved', 'rejected')")
            ->orderByDesc('created_at')
            ->paginate($request->integer('per_page', 15));

        return response()->json([
            'status' => 'success',
            'data' => $payments,
        ]);
    }

    /**
     * Menyetujui bukti transfer warga.
     * Menjalankan PaymentSettlementService::approvePayment() yang memvalidasi Full & Exact Amount,
     * menerbitkan kwitansi PDF, dan mencatat pemasukan kas secara atomik.
     */
    public function approve(Request $request, DuesPayment $payment): JsonResponse
    {
        $result = $this->settlementService->approvePayment($payment, $request->user(), $request);

        return response()->json([
            'status' => 'success',
            'message' => 'Pembayaran iuran disetujui, kwitansi digital telah diterbitkan, dan saldo kas RT otomatis diperbarui.',
            'data' => $result,
        ]);
    }

    /**
     * Menolak bukti transfer warga dengan alasan wajib.
     */
    public function reject(Request $request, DuesPayment $payment): JsonResponse
    {
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $result = $this->settlementService->rejectPayment(
            $payment,
            $request->user(),
            $validated['rejection_reason'],
            $request
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Pembayaran ditolak dan pemberitahuan alasan penolakan telah dikirim ke warga.',
            'data' => $result,
        ]);
    }
}
