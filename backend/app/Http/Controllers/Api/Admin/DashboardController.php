<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Aspiration;
use App\Models\CashTransaction;
use App\Models\DuesBill;
use App\Models\DuesPayment;
use App\Models\Notification;
use App\Models\User;
use App\Services\CashBookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        protected CashBookService $cashBookService
    ) {}

    /**
     * Menyajikan seluruh metrik utama Dashboard Admin sesuai kebutuhan fungsional PRD:
     * - Total saldo kas saat ini, total pemasukan, total pengeluaran, statistik bulanan
     * - Grafik pemasukan dan pengeluaran bulanan
     * - Jumlah warga terdaftar & pending
     * - Jumlah tagihan belum dibayar (unpaid + overdue)
     * - Jumlah pembayaran menunggu verifikasi
     * - Jumlah aspirasi yang belum ditangani (diajukan + diproses)
     * - Notifikasi aktivitas penting
     */
    public function index(Request $request): JsonResponse
    {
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

        $activeResidentsCount = User::where('role', 'warga')->where('account_status', 'active')->count();
        $pendingResidentsCount = User::where('role', 'warga')->where('account_status', 'pending')->count();

        $unpaidBillsCount = DuesBill::whereIn('status', ['unpaid', 'overdue'])->count();
        $unpaidBillsTotalAmount = (float) DuesBill::whereIn('status', ['unpaid', 'overdue'])->sum('amount');

        $pendingPaymentsCount = DuesPayment::where('verification_status', 'pending')->count();
        $unhandledAspirationsCount = Aspiration::whereIn('status', ['diajukan', 'diproses'])->count();

        $recentNotifications = Notification::where('user_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => [
                'cash_summary' => $cashSummary,
                'monthly_chart' => $monthlyChart,
                'metrics' => [
                    'active_residents_count' => $activeResidentsCount,
                    'pending_residents_count' => $pendingResidentsCount,
                    'unpaid_bills_count' => $unpaidBillsCount,
                    'unpaid_bills_total_amount' => round($unpaidBillsTotalAmount, 2),
                    'pending_verifications_count' => $pendingPaymentsCount,
                    'unhandled_aspirations_count' => $unhandledAspirationsCount,
                ],
                'recent_notifications' => $recentNotifications,
            ],
        ]);
    }
}
