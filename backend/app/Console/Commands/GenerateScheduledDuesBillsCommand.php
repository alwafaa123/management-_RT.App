<?php

namespace App\Console\Commands;

use App\Models\DuesBill;
use App\Models\DuesType;
use App\Models\Household;
use App\Models\Notification;
use App\Services\AuditLogService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class GenerateScheduledDuesBillsCommand extends Command
{
    /**
     * Nama command Artisan yang dapat dijalankan oleh Windows Task Scheduler di XAMPP
     * atau dipicu oleh Admin melalui endpoint terproteksi.
     */
    protected $signature = 'silatkas:generate-bills {--year=} {--month=}';

    protected $description = 'Membuat tagihan iuran otomatis (bulanan/tahunan) secara idempoten tanpa duplikasi & memperbarui status tunggakan (overdue).';

    public function handle(): int
    {
        $now = Carbon::now();
        $targetYear = (int) ($this->option('year') ?: $now->year);
        $targetMonth = (int) ($this->option('month') ?: $now->month);

        // 1. Tandai tagihan 'unpaid' yang sudah melewati tanggal jatuh tempo menjadi 'overdue'
        $overdueUpdated = DuesBill::where('status', 'unpaid')
            ->whereDate('due_date', '<', $now->toDateString())
            ->update(['status' => 'overdue']);

        // 2. Ambil seluruh jenis iuran aktif yang mengaktifkan auto_generate
        $autoDuesTypes = DuesType::with('targets')
            ->where('is_active', true)
            ->where('auto_generate', true)
            ->whereIn('billing_cycle', ['monthly', 'yearly'])
            ->get();

        $totalCreated = 0;
        $totalSkipped = 0;

        foreach ($autoDuesTypes as $duesType) {
            $periodMonth = $duesType->billing_cycle === 'monthly' ? $targetMonth : 0;

            // Tentukan daftar rumah (households) yang menjadi target tagihan
            if ($duesType->target_scope === 'all_active') {
                $households = Household::with('activePrimaryUser')
                    ->where('is_billable', true)
                    ->where('residence_status', '!=', 'kosong')
                    ->get();
            } else {
                $targetHouseholdIds = $duesType->targets()
                    ->where('is_active', true)
                    ->pluck('household_id');

                $households = Household::with('activePrimaryUser')
                    ->whereIn('id', $targetHouseholdIds)
                    ->where('is_billable', true)
                    ->get();
            }

            $customAmountsMap = $duesType->targets()
                ->where('is_active', true)
                ->pluck('custom_amount', 'household_id');

            foreach ($households as $household) {
                $exists = DuesBill::where('household_id', $household->id)
                    ->where('dues_type_id', $duesType->id)
                    ->where('period_year', $targetYear)
                    ->where('period_month', $periodMonth)
                    ->where('billing_event_code', 'REGULAR')
                    ->exists();

                if ($exists) {
                    $totalSkipped++;
                    continue;
                }

                $snapshotAmount = $customAmountsMap[$household->id] ?? $duesType->default_amount;
                $dueDay = min(max((int) ($duesType->due_day_of_month ?? 10), 1), 28);
                $dueDate = Carbon::createFromDate($targetYear, $targetMonth, $dueDay)->toDateString();

                $billNumber = sprintf(
                    'INV/RT/%d%02d/H%03d-T%02d',
                    $targetYear,
                    $periodMonth,
                    $household->id,
                    $duesType->id
                );

                DB::transaction(function () use ($duesType, $household, $targetYear, $periodMonth, $snapshotAmount, $dueDate, $billNumber, &$totalCreated) {
                    $bill = DuesBill::create([
                        'bill_number' => $billNumber,
                        'dues_type_id' => $duesType->id,
                        'household_id' => $household->id,
                        'period_year' => $targetYear,
                        'period_month' => $periodMonth,
                        'billing_event_code' => 'REGULAR',
                        'amount' => $snapshotAmount,
                        'due_date' => $dueDate,
                        'status' => 'unpaid',
                        'generation_method' => 'auto_scheduler',
                        'notes' => "Tagihan otomatis periode " . ($periodMonth > 0 ? "{$periodMonth}/{$targetYear}" : "{$targetYear}"),
                        'created_by' => null,
                    ]);

                    if ($household->activePrimaryUser) {
                        Notification::create([
                            'user_id' => $household->activePrimaryUser->id,
                            'type' => 'bill_created',
                            'title' => 'Tagihan Iuran Baru Terbit',
                            'message' => "Tagihan {$duesType->name} ({$bill->bill_number}) sebesar Rp " . number_format((float) $snapshotAmount, 0, ',', '.') . " telah terbit. Jatuh tempo: {$dueDate}.",
                            'reference_type' => 'dues_bill',
                            'reference_id' => $bill->id,
                            'is_read' => false,
                            'created_at' => now(),
                        ]);
                    }

                    $totalCreated++;
                });
            }
        }

        if ($totalCreated > 0 || $overdueUpdated > 0) {
            AuditLogService::record(
                action: 'scheduler.bills_generated',
                auditableType: 'dues_bills',
                auditableId: 0,
                description: "Proses penagihan otomatis selesai. Tagihan baru: {$totalCreated}, Dilewati (sudah ada): {$totalSkipped}, Diperbarui ke overdue: {$overdueUpdated}.",
                newValues: [
                    'period_year' => $targetYear,
                    'period_month' => $targetMonth,
                    'created_count' => $totalCreated,
                    'skipped_count' => $totalSkipped,
                    'overdue_updated' => $overdueUpdated,
                ]
            );
        }

        $this->info("Selesai: {$totalCreated} tagihan baru dibuat, {$totalSkipped} dilewati, {$overdueUpdated} ditandai overdue.");
        return self::SUCCESS;
    }
}
