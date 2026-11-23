<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Aspiration;
use App\Models\AspirationHistory;
use App\Models\Notification;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AspirationManagementController extends Controller
{
    /**
     * Menampilkan seluruh daftar aspirasi warga untuk dikelola Admin.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Aspiration::with([
            'category:id,name,slug',
            'reporter:id,name,phone_number',
            'household:id,house_number,block_rt_note,head_of_family_name',
            'handler:id,name,admin_title',
        ]);

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->integer('category_id'));
        }

        if ($request->filled('submission_type')) {
            $query->where('submission_type', $request->string('submission_type'));
        }

        $aspirations = $query->orderByRaw("FIELD(status, 'diajukan', 'diproses', 'selesai', 'ditolak')")
            ->orderByDesc('created_at')
            ->paginate($request->integer('per_page', 15));

        return response()->json([
            'status' => 'success',
            'data' => $aspirations,
        ]);
    }

    /**
     * Memperbarui status penanganan aspirasi (diajukan -> diproses -> selesai / ditolak)
     * beserta tanggapan resmi Admin dan pencatatan ke tabel aspiration_histories.
     */
    public function updateStatus(Request $request, Aspiration $aspiration): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:diproses,selesai,ditolak'],
            'response_note' => ['required', 'string', 'min:5', 'max:2000'],
            'rejection_reason' => ['required_if:status,ditolak', 'nullable', 'string', 'min:5', 'max:1000'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ], [
            'rejection_reason.required_if' => 'Alasan penolakan wajib diisi secara jelas apabila laporan aspirasi ditolak.',
        ]);

        return DB::transaction(function () use ($request, $aspiration, $validated) {
            $lockedAspiration = Aspiration::where('id', $aspiration->id)->lockForUpdate()->firstOrFail();
            $oldStatus = $lockedAspiration->status;
            $newStatus = $validated['status'];
            $now = now();

            $attachmentPath = null;
            if ($request->hasFile('attachment')) {
                $yearMonth = $now->format('Ym');
                $attachmentPath = $request->file('attachment')->store("aspiration_photos/{$yearMonth}", 'local');
            }

            $lockedAspiration->update([
                'status' => $newStatus,
                'latest_admin_response' => trim($validated['response_note']),
                'rejection_reason' => $newStatus === 'ditolak'
                    ? trim($validated['rejection_reason'] ?? $validated['response_note'])
                    : null,
                'handled_by' => $request->user()->id,
                'handled_at' => $now,
                'resolved_at' => $newStatus === 'selesai' ? $now : $lockedAspiration->resolved_at,
            ]);

            $history = AspirationHistory::create([
                'aspiration_id' => $lockedAspiration->id,
                'changed_by' => $request->user()->id,
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
                'response_note' => trim($validated['response_note']),
                'attachment_file_path' => $attachmentPath,
                'created_at' => $now,
            ]);

            Notification::create([
                'user_id' => $lockedAspiration->user_id,
                'type' => 'aspiration_status_updated',
                'title' => 'Pembaruan Status Aspirasi (' . strtoupper($newStatus) . ')',
                'message' => "Laporan Anda ({$lockedAspiration->ticket_number}: {$lockedAspiration->title}) kini berstatus '{$newStatus}'. Tanggapan RT: {$validated['response_note']}",
                'reference_type' => 'aspiration',
                'reference_id' => $lockedAspiration->id,
                'is_read' => false,
                'created_at' => $now,
            ]);

            AuditLogService::record(
                action: 'aspiration.status_changed',
                auditableType: 'aspirations',
                auditableId: $lockedAspiration->id,
                description: "Admin mengubah status aspirasi {$lockedAspiration->ticket_number} dari '{$oldStatus}' menjadi '{$newStatus}'.",
                oldValues: ['status' => $oldStatus],
                newValues: [
                    'status' => $newStatus,
                    'response_note' => $validated['response_note'],
                    'history_id' => $history->id,
                ],
                request: $request
            );

            return response()->json([
                'status' => 'success',
                'message' => "Status laporan aspirasi berhasil diperbarui menjadi '{$newStatus}'.",
                'data' => $lockedAspiration->fresh([
                    'category:id,name',
                    'reporter:id,name',
                    'household:id,house_number,head_of_family_name',
                    'handler:id,name,admin_title',
                    'histories.actor:id,name,role,admin_title',
                ]),
            ]);
        });
    }
}
