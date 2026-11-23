<?php

namespace App\Http\Controllers\Api\Warga;

use App\Http\Controllers\Controller;
use App\Models\Aspiration;
use App\Models\CashTransaction;
use App\Models\DuesBill;
use App\Models\DuesPayment;
use App\Models\Notification;
use App\Services\CashBookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        protected CashBookService $cashBookService
    ) {}

    /**
     * Menyajikan seluruh informasi Dashboard Warga sesuai PRD:
     * - Saldo kas RT saat ini & ringkasan pemasukan/pengeluaran
     * - Grafik keuangan tahun berjalan
     * - Daftar pengeluaran terakhir RT
     * - Tagihan iuran rumah warga yang belum dibayar
     * - Riwayat pembayaran terakhir
     * - Status aspirasi milik warga
     * - Notifikasi penting
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $year = $request->integer('year', (int) now()->year);
        $month = $request->integer('month', (int) now()->month);

        $cashSummary = $this->cashBookService->getBalanceSummary($year, $month);

        $monthlyChart = CashTransaction::selectRaw("
                MONTH(transaction_date) as month,
                SUM(CASE WHEN transaction_type = 'income' THEN amount ELSE 0 END) as total_income,
                SUM(CASE WHEN transaction_type = 'expense' THEN amount ELSE 0 END) as total_expense
            ")
            ->where('status', 'posted')
            ->whereYear('transaction_date', $year)
            ->groupByRaw('MONTH(transaction_date)')
            ->orderByRaw('MONTH(transaction_date)')
            ->get();

        $latestExpenses = CashTransaction::with('category:id,name')
            ->where('status', 'posted')
            ->where('transaction_type', 'expense')
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->limit(5)
            ->get(['id', 'reference_number', 'category_id', 'transaction_date', 'amount', 'title', 'description']);

        $activeBills = DuesBill::with('duesType:id,name')
            ->where('household_id', $user->household_id)
            ->whereIn('status', ['overdue', 'unpaid', 'pending_verification'])
            ->orderBy('due_date')
            ->get();

        $recentPayments = DuesPayment::with(['bill.duesType:id,name', 'settlement:id,dues_payment_id,receipt_number'])
            ->where('submitted_by', $user->id)
            ->orderByDesc('created_at')
            ->limit(5)
            ->get();

        $myAspirations = Aspiration::with('category:id,name')
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->limit(5)
            ->get(['id', 'ticket_number', 'category_id', 'submission_type', 'title', 'status', 'latest_admin_response', 'created_at']);

        $unreadNotifications = Notification::where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => [
                'cash_summary' => $cashSummary,
                'monthly_chart' => $monthlyChart,
                'latest_expenses' => $latestExpenses,
                'my_unpaid_bills' => $activeBills,
                'my_recent_payments' => $recentPayments,
                'my_aspirations' => $myAspirations,
                'notifications' => $unreadNotifications,
            ],
        ]);
    }
}
