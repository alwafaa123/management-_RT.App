<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\DuesBill;
use App\Models\DuesType;
use App\Models\Household;
use App\Models\Notification;
use App\Models\User;
use App\Services\AuditLogService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ResidentController extends Controller
{
    /**
     * Melihat daftar warga & filter berdasarkan status akun atau nomor rumah.
     */
    public function index(Request $request): JsonResponse
    {
        $query = User::with([
            'household:id,house_number,block_rt_note,head_of_family_name,residence_status,is_billable',
            'approver:id,name,admin_title',
        ])->where('role', 'warga');

        if ($request->filled('account_status')) {
            $query->where('account_status', $request->string('account_status'));
        }

        if ($request->filled('search')) {
            $search = trim($request->string('search'));
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone_number', 'like', "%{$search}%")
                  ->orWhereHas('household', function ($hq) use ($search) {
                      $hq->where('house_number', 'like', "%{$search}%")
                         ->orWhere('head_of_family_name', 'like', "%{$search}%");
                  });
            });
        }

        $residents = $query->orderByRaw("FIELD(account_status, 'pending', 'active', 'inactive', 'rejected')")
            ->orderByDesc('created_at')
            ->paginate($request->integer('per_page', 15));

        return response()->json([
            'status' => 'success',
            'data' => $residents,
        ]);
    }

    /**
     * Melihat detail identitas lengkap warga (termasuk dekripsi NIK & Nomor KK khusus untuk Admin).
     */
    public function show(User $user): JsonResponse
    {
        if ($user->role !== 'warga') {
            return response()->json([
                'status' => 'error',
                'message' => 'Data pengguna bukan merupakan akun warga.',
            ], 404);
        }

        $user->load([
            'household',
            'invitationCode:id,code,description',
            'approver:id,name,admin_title',
        ]);

        $householdData = $user->household ? [
            'id' => $user->household->id,
            'house_number' => $user->household->house_number,
            'block_rt_note' => $user->household->block_rt_note,
            'head_of_family_name' => $user->household->head_of_family_name,
            'residence_status' => $user->household->residence_status,
            'is_billable' => $user->household->is_billable,
            // Khusus Admin berwenang: tampilkan hasil dekripsi KK & NIK untuk verifikasi keabsahan warga
            'kk_number_decrypted' => $user->household->kk_number_encrypted,
            'nik_head_decrypted' => $user->household->nik_head_encrypted,
        ] : null;

        return response()->json([
            'status' => 'success',
            'data' => [
                'user' => $user,
                'household_verified_detail' => $householdData,
            ],
        ]);
    }

    /**
     * Menyetujui pendaftaran akun warga (pending -> active).
     * Menjamin 1 akun warga aktif per rumah & men-trigger tagihan berjalan jika dikonfigurasi.
     */
    public function approve(Request $request, User $user): JsonResponse
    {
        if ($user->role !== 'warga') {
            return response()->json([
                'status' => 'error',
                'message' => 'Hanya akun warga yang dapat diverifikasi pada menu ini.',
            ], 422);
        }

        if ($user->account_status === 'active') {
            return response()->json([
                'status' => 'error',
                'message' => 'Akun warga ini sudah berstatus aktif.',
            ], 422);
        }

        return DB::transaction(function () use ($request, $user) {
            // Kunci record user dan household
            $lockedUser = User::where('id', $user->id)->lockForUpdate()->firstOrFail();
            $household = Household::where('id', $lockedUser->household_id)->lockForUpdate()->first();

            if (!$household) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Akun warga tidak memiliki keterkaitan data rumah (household_id kosong).',
                ], 422);
            }

            // Periksa apakah sudah ada akun warga aktif lain pada rumah tersebut
            $existingActiveUser = User::where('household_id', $household->id)
                ->where('role', 'warga')
                ->where('account_status', 'active')
                ->where('id', '!=', $lockedUser->id)
                ->first();

            if ($existingActiveUser) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Gagal menyetujui: Rumah {$household->house_number} sudah memiliki akun warga aktif atas nama {$existingActiveUser->name}. Nonaktifkan akun lama terlebih dahulu jika terjadi pergantian penghuni.",
                ], 422);
            }

            $oldStatus = $lockedUser->account_status;

            $lockedUser->update([
                'account_status' => 'active',
                'rejection_reason' => null,
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
            ]);

            // Trigger otomatis pembuatan tagihan periode berjalan untuk rumah warga baru (jika belum ada)
            $generatedBillsCount = $this->generateCurrentPeriodBillsForNewHousehold($household, $request->user()->id);

            Notification::create([
                'user_id' => $lockedUser->id,
                'type' => 'account_approved',
                'title' => 'Akun Anda Telah Disetujui',
                'message' => "Selamat datang di SILATKAS-RT. Akun Anda untuk Rumah {$household->house_number} telah diverifikasi dan diaktifkan oleh Pengurus RT.",
                'reference_type' => 'user',
                'reference_id' => $lockedUser->id,
                'is_read' => false,
                'created_at' => now(),
            ]);

            AuditLogService::record(
                action: 'user.approved',
                auditableType: 'users',
                auditableId: $lockedUser->id,
                description: "Admin menyetujui akun warga {$lockedUser->name} (Rumah {$household->house_number}). Tagihan otomatis dibuat: {$generatedBillsCount}.",
                oldValues: ['account_status' => $oldStatus],
                newValues: ['account_status' => 'active', 'approved_by' => $request->user()->id],
                request: $request
            );

            return response()->json([
                'status' => 'success',
                'message' => "Akun warga {$lockedUser->name} berhasil disetujui dan diaktifkan.",
                'data' => [
                    'user' => $lockedUser->fresh(['household', 'approver:id,name,admin_title']),
                    'auto_generated_bills_count' => $generatedBillsCount,
                ],
            ]);
        });
    }

    /**
     * Menolak pendaftaran akun warga (pending -> rejected) dengan alasan wajib.
     */
    public function reject(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        if ($user->role !== 'warga' || $user->account_status !== 'pending') {
            return response()->json([
                'status' => 'error',
                'message' => 'Hanya pendaftaran warga berstatus menunggu verifikasi (pending) yang dapat ditolak.',
            ], 422);
        }

        return DB::transaction(function () use ($request, $user, $validated) {
            $oldStatus = $user->account_status;

            $user->update([
                'account_status' => 'rejected',
                'rejection_reason' => $validated['rejection_reason'],
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
            ]);

            // Cabut seluruh token jika ada
            $user->tokens()->delete();

            AuditLogService::record(
                action: 'user.rejected',
                auditableType: 'users',
                auditableId: $user->id,
                description: "Admin menolak pendaftaran warga {$user->name}. Alasan: {$validated['rejection_reason']}",
                oldValues: ['account_status' => $oldStatus],
                newValues: ['account_status' => 'rejected', 'rejection_reason' => $validated['rejection_reason']],
                request: $request
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Pendaftaran akun warga telah ditolak.',
                'data' => $user,
            ]);
        });
    }

    /**
     * Mengaktifkan atau menonaktifkan akun warga (misal karena pindah rumah / pergantian penghuni).
     */
    public function updateStatus(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'account_status' => ['required', 'in:active,inactive'],
            'reason_note' => ['nullable', 'string', 'max:500'],
        ]);

        if ($user->role !== 'warga') {
            return response()->json([
                'status' => 'error',
                'message' => 'Perubahan status ini khusus untuk akun warga.',
            ], 422);
        }

        return DB::transaction(function () use ($request, $user, $validated) {
            $lockedUser = User::where('id', $user->id)->lockForUpdate()->firstOrFail();

            if ($validated['account_status'] === 'active' && $lockedUser->account_status !== 'active') {
                // Pastikan belum ada akun warga aktif lain di rumah yang sama
                $conflict = User::where('household_id', $lockedUser->household_id)
                    ->where('role', 'warga')
                    ->where('account_status', 'active')
                    ->where('id', '!=', $lockedUser->id)
                    ->first();

                if ($conflict) {
                    return response()->json([
                        'status' => 'error',
                        'message' => "Tidak dapat mengaktifkan akun ini karena rumah tersebut sudah memiliki akun aktif atas nama {$conflict->name}.",
                    ], 422);
                }
            }

            $oldStatus = $lockedUser->account_status;
            $lockedUser->update([
                'account_status' => $validated['account_status'],
            ]);

            // Jika dinonaktifkan, cabut semua token Sanctum agar otomatis logout
            if ($validated['account_status'] === 'inactive') {
                $lockedUser->tokens()->delete();
            }

            AuditLogService::record(
                action: 'user.status_updated',
                auditableType: 'users',
                auditableId: $lockedUser->id,
                description: "Admin mengubah status akun warga {$lockedUser->name} dari {$oldStatus} menjadi {$validated['account_status']}.",
                oldValues: ['account_status' => $oldStatus],
                newValues: ['account_status' => $validated['account_status'], 'note' => $validated['reason_note'] ?? null],
                request: $request
            );

            return response()->json([
                'status' => 'success',
                'message' => "Status akun warga berhasil diubah menjadi {$validated['account_status']}.",
                'data' => $lockedUser,
            ]);
        });
    }

    /**
     * Helper internal: Membuat tagihan periode berjalan bagi rumah yang baru disetujui,
     * khusus untuk jenis iuran aktif yang memiliki apply_to_new_households = true.
     */
    private function generateCurrentPeriodBillsForNewHousehold(Household $household, int $adminId): int
    {
        if (!$household->is_billable || $household->residence_status === 'kosong') {
            return 0;
        }

        $now = Carbon::now();
        $year = (int) $now->year;
        $month = (int) $now->month;

        $eligibleDuesTypes = DuesType::where('is_active', true)
            ->where('apply_to_new_households', true)
            ->where('target_scope', 'all_active')
            ->whereIn('billing_cycle', ['monthly', 'yearly'])
            ->get();

        $createdCount = 0;

        foreach ($eligibleDuesTypes as $duesType) {
            $periodMonth = $duesType->billing_cycle === 'monthly' ? $month : 0;

            $alreadyExists = DuesBill::where('household_id', $household->id)
                ->where('dues_type_id', $duesType->id)
                ->where('period_year', $year)
                ->where('period_month', $periodMonth)
                ->where('billing_event_code', 'REGULAR')
                ->exists();

            if ($alreadyExists) {
                continue;
            }

            $dueDay = min(max((int) ($duesType->due_day_of_month ?? 10), 1), 28);
            $dueDate = Carbon::createFromDate($year, $month, $dueDay);
            if ($dueDate->isPast()) {
                $dueDate = $now->copy()->addDays(7);
            }

            $billNumber = sprintf(
                'INV/RT/%d%02d/H%03d-T%02d',
                $year,
                $periodMonth,
                $household->id,
                $duesType->id
            );

            DuesBill::create([
                'bill_number' => $billNumber,
                'dues_type_id' => $duesType->id,
                'household_id' => $household->id,
                'period_year' => $year,
                'period_month' => $periodMonth,
                'billing_event_code' => 'REGULAR',
                'amount' => $duesType->default_amount,
                'due_date' => $dueDate->toDateString(),
                'status' => 'unpaid',
                'generation_method' => 'new_household_trigger',
                'notes' => 'Tagihan otomatis warga/rumah baru disetujui pada periode berjalan.',
                'created_by' => $adminId,
            ]);

            $createdCount++;
        }

        return $createdCount;
    }
}
