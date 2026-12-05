<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\CashTransaction;
use App\Models\CashTransactionCategory;
use App\Services\AuditLogService;
use App\Services\CashBookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CashTransactionController extends Controller
{
    public function __construct(
        protected CashBookService $cashBookService
    ) {}

    /**
     * Menampilkan riwayat buku kas beserta ringkasan saldo real-time.
     */
    public function index(Request $request): JsonResponse
    {
        $year = $request->filled('year') ? $request->integer('year') : null;
        $month = $request->filled('month') ? $request->integer('month') : null;

        $query = CashTransaction::with([
            'category:id,name,type,code',
            'creator:id,name,admin_title',
            'settlement:id,receipt_number,dues_bill_id',
        ]);

        if ($request->filled('transaction_type')) {
            $query->where('transaction_type', $request->string('transaction_type'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        } else {
            $query->where('status', 'posted');
        }

        if ($year !== null) {
            $query->whereYear('transaction_date', $year);
        }

        if ($month !== null && $month > 0) {
            $query->whereMonth('transaction_date', $month);
        }

        $transactions = $query->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        return response()->json([
            'status' => 'success',
            'summary' => $this->cashBookService->getBalanceSummary($year, $month),
            'data' => $transactions,
        ]);
    }

    /**
     * Menampilkan transaksi manual yang dipindahkan ke sampah dan masih dapat dipulihkan.
     */
    public function trash(Request $request): JsonResponse
    {
        $transactions = CashTransaction::onlyTrashed()
            ->whereIn('source_type', ['manual_income', 'manual_expense'])
            ->whereNull('settlement_id')
            ->with([
                'category:id,name,type,code',
                'creator:id,name,admin_title',
            ])
            ->orderByDesc('deleted_at')
            ->paginate($request->integer('per_page', 20));

        return response()->json([
            'status' => 'success',
            'summary' => $this->cashBookService->getBalanceSummary(),
            'data' => $transactions,
        ]);
    }

    /**
     * Menambahkan transaksi kas manual (Pemasukan non-iuran atau Pengeluaran kas RT).
     * Aturan:
     * 1. Kategori INC_DUES (is_system_locked = true) TIDAK BOLEH dipilih secara manual (mencegah double counting).
     * 2. Pengeluaran (expense) WAJIB mengunggah file foto nota/struk bukti transaksi.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category_id' => ['required', 'integer', 'exists:cash_transaction_categories,id'],
            'transaction_type' => ['required', 'in:income,expense'],
            'transaction_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:100'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'attachment' => [
                $request->input('transaction_type') === 'expense' ? 'required' : 'nullable',
                'file',
                'mimes:jpg,jpeg,png,pdf',
                'max:5120', // Maksimal 5 MB
            ],
        ], [
            'attachment.required' => 'Transaksi pengeluaran kas wajib menyertakan unggahan foto nota atau struk bukti transaksi.',
        ]);

        $category = CashTransactionCategory::findOrFail($validated['category_id']);

        // Pastikan tipe kategori cocok dengan tipe transaksi
        if ($category->type !== $validated['transaction_type']) {
            return response()->json([
                'status' => 'error',
                'message' => "Kategori '{$category->name}' bertipe {$category->type} dan tidak dapat digunakan untuk transaksi {$validated['transaction_type']}.",
            ], 422);
        }

        // Cegah Admin memilih kategori Iuran Warga secara manual (Anti-Double Counting)
        if ($category->is_system_locked || $category->code === 'INC_DUES') {
            return response()->json([
                'status' => 'error',
                'message' => 'Kategori Pemasukan Iuran Warga dikelola secara otomatis dari verifikasi pembayaran iuran dan tidak boleh diinput secara manual.',
            ], 422);
        }

        return DB::transaction(function () use ($validated, $category, $request) {
            $filePath = null;
            $originalName = null;
            $mimeType = null;
            $fileSize = null;

            if ($request->hasFile('attachment')) {
                $file = $request->file('attachment');
                $yearMonth = now()->format('Ym');
                $filePath = $file->store("cash_attachments/{$yearMonth}", 'local');
                $originalName = $file->getClientOriginalName();
                $mimeType = $file->getClientMimeType();
                $fileSize = $file->getSize();
            }

            $prefix = $validated['transaction_type'] === 'income' ? 'KAS/IN' : 'KAS/OUT';
            $refNumber = sprintf('%s/%s/M-%s', $prefix, now()->format('Ym'), strtoupper(substr(uniqid(), -6)));

            $transaction = CashTransaction::create([
                'reference_number' => $refNumber,
                'category_id' => $category->id,
                'transaction_type' => $validated['transaction_type'],
                'source_type' => $validated['transaction_type'] === 'income' ? 'manual_income' : 'manual_expense',
                'settlement_id' => null,
                'transaction_date' => $validated['transaction_date'],
                'amount' => $validated['amount'],
                'title' => trim($validated['title']),
                'description' => $validated['description'] ?? null,
                'attachment_file_path' => $filePath,
                'attachment_original_name' => $originalName,
                'attachment_mime_type' => $mimeType,
                'attachment_file_size' => $fileSize,
                'status' => 'posted',
                'created_by' => $request->user()->id,
            ]);

            AuditLogService::record(
                action: 'cash_transaction.created',
                auditableType: 'cash_transactions',
                auditableId: $transaction->id,
                description: "Admin mencatat {$transaction->source_type} ({$transaction->reference_number}): {$transaction->title} sebesar Rp " . number_format((float) $transaction->amount, 0, ',', '.') . ".",
                newValues: $transaction->toArray(),
                request: $request
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Transaksi kas berhasil disimpan dan saldo telah diperbarui.',
                'data' => $transaction->load('category:id,name,type'),
                'summary' => $this->cashBookService->getBalanceSummary(),
            ], 201);
        });
    }

    /**
     * Membatalkan (void) transaksi kas manual dengan alasan yang jelas tanpa menghapus jejak histori.
     * Transaksi yang berasal dari pembayaran iuran warga yang sudah berkwitansi (dues_payment) TIDAK BOLEH di-void sembarangan.
     */
    public function voidTransaction(Request $request, int $cashTransactionId): JsonResponse
    {
        $validated = $request->validate([
            'voided_reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        $cashTransaction = CashTransaction::withTrashed()->findOrFail($cashTransactionId);

        if ($cashTransaction->source_type === 'dues_payment' || $cashTransaction->settlement_id !== null) {
            return response()->json([
                'status' => 'error',
                'message' => 'Transaksi pemasukan kas yang berasal dari pembayaran iuran warga yang telah memiliki kwitansi sah tidak dapat dibatalkan atau dihapus.',
            ], 422);
        }

        if ($cashTransaction->status === 'voided') {
            return response()->json([
                'status' => 'error',
                'message' => 'Transaksi kas ini sudah berstatus dibatalkan (voided).',
            ], 422);
        }

        return DB::transaction(function () use ($request, $cashTransaction, $validated) {
            $cashTransaction->update([
                'status' => 'voided',
                'voided_reason' => trim($validated['voided_reason']),
                'voided_by' => $request->user()->id,
                'voided_at' => now(),
                'updated_by' => $request->user()->id,
            ]);

            AuditLogService::record(
                action: 'cash_transaction.voided',
                auditableType: 'cash_transactions',
                auditableId: $cashTransaction->id,
                description: "Admin membatalkan (void) transaksi kas manual {$cashTransaction->reference_number}. Alasan: {$validated['voided_reason']}",
                oldValues: ['status' => 'posted'],
                newValues: ['status' => 'voided', 'voided_reason' => $validated['voided_reason']],
                request: $request
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Transaksi kas berhasil dibatalkan (void).' . ($cashTransaction->trashed()
                    ? ' Transaksi tetap berada di Sampah.'
                    : ' Saldo kas telah disesuaikan.'),
                'data' => $cashTransaction,
                'summary' => $this->cashBookService->getBalanceSummary(),
            ]);
        });
    }

    /**
     * Memindahkan transaksi manual ke sampah tanpa menghapus jejak dan lampirannya secara permanen.
     */
    public function destroy(Request $request, CashTransaction $cashTransaction): JsonResponse
    {
        if (!$this->isManualTransaction($cashTransaction)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Hanya transaksi kas manual yang dapat dipindahkan ke sampah. Transaksi iuran dan penyesuaian kas tetap terlindungi.',
            ], 422);
        }

        if ($cashTransaction->reversalEntry()->exists()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Transaksi ini sudah memiliki penyesuaian pembalik dan tidak dapat dipindahkan ke sampah.',
            ], 422);
        }

        return DB::transaction(function () use ($request, $cashTransaction) {
            $oldValues = [
                'status' => $cashTransaction->status,
                'deleted_at' => null,
            ];

            $cashTransaction->update(['updated_by' => $request->user()->id]);
            $cashTransaction->delete();

            AuditLogService::record(
                action: 'cash_transaction.trashed',
                auditableType: 'cash_transactions',
                auditableId: $cashTransaction->id,
                description: "Admin memindahkan transaksi kas manual {$cashTransaction->reference_number} ke sampah.",
                oldValues: $oldValues,
                newValues: ['status' => $cashTransaction->status, 'deleted_at' => $cashTransaction->deleted_at],
                request: $request
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Transaksi dipindahkan ke sampah dan saldo kas telah disesuaikan. Anda dapat memulihkannya kapan saja.',
                'summary' => $this->cashBookService->getBalanceSummary(),
            ]);
        });
    }

    /**
     * Memulihkan transaksi manual yang sebelumnya dipindahkan ke sampah.
     */
    public function restore(Request $request, int $cashTransactionId): JsonResponse
    {
        $cashTransaction = CashTransaction::withTrashed()->findOrFail($cashTransactionId);

        if (!$cashTransaction->trashed()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Transaksi ini tidak berada di sampah.',
            ], 422);
        }

        if (!$this->isManualTransaction($cashTransaction)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Hanya transaksi kas manual yang dapat dipulihkan melalui fitur ini.',
            ], 422);
        }

        return DB::transaction(function () use ($request, $cashTransaction) {
            $deletedAt = $cashTransaction->deleted_at;
            $cashTransaction->updated_by = $request->user()->id;
            $cashTransaction->restore();

            AuditLogService::record(
                action: 'cash_transaction.restored',
                auditableType: 'cash_transactions',
                auditableId: $cashTransaction->id,
                description: "Admin memulihkan transaksi kas manual {$cashTransaction->reference_number} dari sampah.",
                oldValues: ['deleted_at' => $deletedAt],
                newValues: ['deleted_at' => null, 'status' => $cashTransaction->status],
                request: $request
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Transaksi berhasil dipulihkan.' . ($cashTransaction->status === 'posted' ? ' Saldo kas telah diperbarui.' : ''),
                'data' => $cashTransaction->load('category:id,name,type'),
                'summary' => $this->cashBookService->getBalanceSummary(),
            ]);
        });
    }

    private function isManualTransaction(CashTransaction $cashTransaction): bool
    {
        return in_array($cashTransaction->source_type, ['manual_income', 'manual_expense'], true)
            && $cashTransaction->settlement_id === null
            && $cashTransaction->reversal_of_transaction_id === null;
    }
}
