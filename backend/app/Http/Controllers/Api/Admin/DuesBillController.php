<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\DuesBill;
use App\Models\DuesType;
use App\Models\Household;
use App\Models\Notification;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DuesBillController extends Controller
{
    /**
     * Menampilkan daftar tagihan warga beserta filter status, periode, jenis iuran, atau daftar tunggakan.
     */
    public function index(Request $request): JsonResponse
    {
        $query = DuesBill::with([
            'duesType:id,name,billing_cycle',
            'household:id,house_number,block_rt_note,head_of_family_name',
            'settlement:id,dues_bill_id,receipt_number,receipt_issued_at',
        ]);

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->boolean('arrears_only')) {
            $query->whereIn('status', ['unpaid', 'overdue']);
        }

        if ($request->filled('dues_type_id')) {
            $query->where('dues_type_id', $request->integer('dues_type_id'));
        }

        if ($request->filled('period_year')) {
            $query->where('period_year', $request->integer('period_year'));
        }

        if ($request->filled('period_month')) {
            $query->where('period_month', $request->integer('period_month'));
        }

        if ($request->filled('household_id')) {
            $query->where('household_id', $request->integer('household_id'));
        }

        $bills = $query->orderByDesc('period_year')
            ->orderByDesc('period_month')
            ->orderBy('household_id')
            ->paginate($request->integer('per_page', 20));

        return response()->json([
            'status' => 'success',
            'data' => $bills,
        ]);
    }

    /**
     * Membuat tagihan secara manual (untuk seluruh warga aktif atau rumah tertentu)
     * dengan proteksi pencegahan tagihan ganda pada periode & event yang sama.
     */
    public function storeManualBills(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'dues_type_id' => ['required', 'integer', 'exists:dues_types,id'],
            'period_year' => ['required', 'integer', 'min:2024', 'max:2100'],
            'period_month' => ['nullable', 'integer', 'min:0', 'max:12'],
            'billing_event_code' => ['nullable', 'string', 'max:50'],
            'due_date' => ['required', 'date'],
            'custom_amount' => ['nullable', 'numeric', 'min:1000'],
            'household_ids' => ['nullable', 'array'],
            'household_ids.*' => ['integer', 'exists:households,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $duesType = DuesType::findOrFail($validated['dues_type_id']);

        $periodMonth = $duesType->billing_cycle === 'monthly'
            ? (int) ($validated['period_month'] ?: now()->month)
            : 0;

        $eventCode = $duesType->billing_cycle === 'one_time'
            ? strtoupper(Str::slug($validated['billing_event_code'] ?? ('EVT-' . now()->format('YmdHis')), '_'))
            : strtoupper(trim($validated['billing_event_code'] ?? 'REGULAR'));

        if (!empty($validated['household_ids'])) {
            $households = Household::with('activePrimaryUser')
                ->whereIn('id', $validated['household_ids'])
                ->get();
        } else {
            $households = Household::with('activePrimaryUser')
                ->where('is_billable', true)
                ->where('residence_status', '!=', 'kosong')
                ->get();
        }

        $createdBills = [];
        $skippedHouses = [];

        DB::transaction(function () use ($households, $duesType, $validated, $periodMonth, $eventCode, $request, &$createdBills, &$skippedHouses) {
            foreach ($households as $household) {
                $exists = DuesBill::where('household_id', $household->id)
                    ->where('dues_type_id', $duesType->id)
                    ->where('period_year', $validated['period_year'])
                    ->where('period_month', $periodMonth)
                    ->where('billing_event_code', $eventCode)
                    ->exists();

                if ($exists) {
                    $skippedHouses[] = $household->house_number;
                    continue;
                }

                $amount = $validated['custom_amount'] ?? $duesType->default_amount;
                $suffix = $eventCode !== 'REGULAR' ? '-' . substr($eventCode, 0, 8) : '';
                $billNumber = sprintf(
                    'INV/RT/%d%02d/H%03d-T%02d%s',
                    $validated['period_year'],
                    $periodMonth,
                    $household->id,
                    $duesType->id,
                    $suffix
                );

                $bill = DuesBill::create([
                    'bill_number' => $billNumber,
                    'dues_type_id' => $duesType->id,
                    'household_id' => $household->id,
                    'period_year' => $validated['period_year'],
                    'period_month' => $periodMonth,
                    'billing_event_code' => $eventCode,
                    'amount' => $amount,
                    'due_date' => $validated['due_date'],
                    'status' => 'unpaid',
                    'generation_method' => 'manual',
                    'notes' => $validated['notes'] ?? null,
                    'created_by' => $request->user()->id,
                ]);

                if ($household->activePrimaryUser) {
                    Notification::create([
                        'user_id' => $household->activePrimaryUser->id,
                        'type' => 'bill_created',
                        'title' => 'Tagihan Iuran Baru',
                        'message' => "Tagihan {$duesType->name} ({$bill->bill_number}) sebesar Rp " . number_format((float) $amount, 0, ',', '.') . " telah diterbitkan.",
                        'reference_type' => 'dues_bill',
                        'reference_id' => $bill->id,
                        'is_read' => false,
                        'created_at' => now(),
                    ]);
                }

                $createdBills[] = $bill;
            }

            AuditLogService::record(
                action: 'dues_bill.manual_batch_created',
                auditableType: 'dues_bills',
                auditableId: $duesType->id,
                description: "Admin menerbitkan " . count($createdBills) . " tagihan manual untuk {$duesType->name} (Dilewati karena sudah ada: " . count($skippedHouses) . ").",
                newValues: [
                    'dues_type_id' => $duesType->id,
                    'period_year' => $validated['period_year'],
                    'period_month' => $periodMonth,
                    'billing_event_code' => $eventCode,
                    'created_count' => count($createdBills),
                    'skipped_houses' => $skippedHouses,
                ],
                request: $request
            );
        });

        return response()->json([
            'status' => 'success',
            'message' => count($createdBills) . ' tagihan berhasil diterbitkan (' . count($skippedHouses) . ' rumah dilewati karena tagihan periode tersebut sudah ada).',
            'data' => [
                'created_count' => count($createdBills),
                'skipped_houses' => $skippedHouses,
                'bills' => $createdBills,
            ],
        ], 201);
    }

    /**
     * Memicu eksekusi penagihan otomatis periode berjalan dari dashboard Admin (sangat berguna di lokal XAMPP).
     */
    public function triggerAutoGenerate(Request $request): JsonResponse
    {
        $year = $request->integer('period_year', (int) now()->year);
        $month = $request->integer('period_month', (int) now()->month);

        Artisan::call('silatkas:generate-bills', [
            '--year' => $year,
            '--month' => $month,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Proses pembuatan tagihan otomatis selesai dijalankan.',
            'command_output' => trim(Artisan::output()),
        ]);
    }
}
