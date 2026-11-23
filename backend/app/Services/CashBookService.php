<?php

namespace App\Services;

use App\Models\CashTransaction;
use App\Models\CashTransactionCategory;
use App\Models\DuesBillSettlement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashBookService
{
    /**
     * Menghitung ringkasan saldo kas RT secara real-time.
     * Hanya menghitung transaksi yang berstatus 'posted'.
     */
    public function getBalanceSummary(?int $year = null, ?int $month = null): array
    {
        $totalIncome = (float) CashTransaction::where('status', 'posted')
            ->where('transaction_type', 'income')
            ->sum('amount');

        $totalExpense = (float) CashTransaction::where('status', 'posted')
            ->where('transaction_type', 'expense')
            ->sum('amount');

        $currentBalance = $totalIncome - $totalExpense;

        $periodQuery = CashTransaction::where('status', 'posted');
        if ($year !== null) {
            $periodQuery->whereYear('transaction_date', $year);
        }
        if ($month !== null && $month > 0) {
            $periodQuery->whereMonth('transaction_date', $month);
        }

        $periodIncome = (float) (clone $periodQuery)->where('transaction_type', 'income')->sum('amount');
        $periodExpense = (float) (clone $periodQuery)->where('transaction_type', 'expense')->sum('amount');

        return [
            'current_balance' => round($currentBalance, 2),
            'total_income_all_time' => round($totalIncome, 2),
            'total_expense_all_time' => round($totalExpense, 2),
            'period_filter' => [
                'year' => $year,
                'month' => $month,
                'income' => round($periodIncome, 2),
                'expense' => round($periodExpense, 2),
                'net_cashflow' => round($periodIncome - $periodExpense, 2),
            ],
        ];
    }

    /**
     * Membuat transaksi pemasukan kas otomatis dari Settlement pembayaran iuran warga.
     * Dijamin Anti-Double Counting karena diikat ke settlement_id (UNIQUE).
     */
    public function recordAutomaticDuesIncome(DuesBillSettlement $settlement, User $admin): CashTransaction
    {
        // Cari kategori sistem khusus Pemasukan Iuran Warga (INC_DUES)
        $duesCategory = CashTransactionCategory::where('code', 'INC_DUES')
            ->where('type', 'income')
            ->first();

        if (!$duesCategory) {
            throw ValidationException::withMessages([
                'category' => ['Kategori sistem INC_DUES (Pemasukan Iuran Warga) belum tersedia di database. Jalankan CashCategorySeeder terlebih dahulu.'],
            ]);
        }

        // Cek apakah settlement ini sudah pernah dibuatkan transaksi kas
        $existingTx = CashTransaction::where('settlement_id', $settlement->id)->first();
        if ($existingTx) {
            return $existingTx;
        }

        $bill = $settlement->bill()->with(['duesType', 'household'])->firstOrFail();
        $payment = $settlement->payment()->firstOrFail();

        $refNumber = sprintf('KAS/IN/%s/STL-%05d', now()->format('Ym'), $settlement->id);
        $periodLabel = $bill->period_month > 0
            ? sprintf('%02d/%d', $bill->period_month, $bill->period_year)
            : (string) $bill->period_year;

        return CashTransaction::create([
            'reference_number' => $refNumber,
            'category_id' => $duesCategory->id,
            'transaction_type' => 'income',
            'source_type' => 'dues_payment',
            'settlement_id' => $settlement->id,
            'reversal_of_transaction_id' => null,
            'transaction_date' => $payment->payment_date->toDateString(),
            'amount' => $payment->paid_amount,
            'title' => "Iuran {$bill->duesType->name} - Rumah {$bill->household->house_number} ({$periodLabel})",
            'description' => "Pemasukan otomatis dari pelunasan tagihan {$bill->bill_number} dengan No. Kwitansi {$settlement->receipt_number}.",
            'attachment_file_path' => $payment->proof_file_path,
            'attachment_original_name' => $payment->proof_original_name,
            'attachment_mime_type' => $payment->proof_mime_type,
            'attachment_file_size' => $payment->proof_file_size,
            'status' => 'posted',
            'created_by' => $admin->id,
        ]);
    }
}
