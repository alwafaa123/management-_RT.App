<?php

namespace App\Http\Controllers\Api\Warga;

use App\Http\Controllers\Controller;
use App\Models\CashTransaction;
use App\Services\CashBookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CashTransparencyController extends Controller
{
    public function __construct(
        protected CashBookService $cashBookService
    ) {}

    /**
     * Halaman Transparansi Keuangan RT untuk Warga Terverifikasi.
     * Menampilkan saldo kas saat ini, ringkasan bulanan, grafik arus kas, dan rincian pemasukan/pengeluaran.
     */
    public function index(Request $request): JsonResponse
    {
        $year = $request->integer('year', (int) now()->year);
        $month = $request->filled('month') ? $request->integer('month') : null;

        $query = CashTransaction::with(['category:id,name,type'])
            ->select([
                'id',
                'reference_number',
                'category_id',
                'transaction_type',
                'source_type',
                'transaction_date',
                'amount',
                'title',
                'description',
                'attachment_file_path',
                'created_at',
            ])
            ->where('status', 'posted')
            ->whereYear('transaction_date', $year);

        if ($month !== null && $month > 0) {
            $query->whereMonth('transaction_date', $month);
        }

        if ($request->filled('transaction_type')) {
            $query->where('transaction_type', $request->string('transaction_type'));
        }

        $transactions = $query->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        // Data grafik rekapitulasi bulanan selama 1 tahun penuh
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

        return response()->json([
            'status' => 'success',
            'summary' => $this->cashBookService->getBalanceSummary($year, $month),
            'monthly_chart' => $monthlyChart,
            'data' => $transactions,
        ]);
    }
}
