<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\InvitationCode;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class InvitationCodeController extends Controller
{
    /**
     * Menampilkan daftar seluruh kode undangan RT.
     */
    public function index(Request $request): JsonResponse
    {
        $codes = InvitationCode::with([
            'household:id,house_number,head_of_family_name',
            'creator:id,name,admin_title',
        ])
            ->orderByDesc('created_at')
            ->paginate($request->integer('per_page', 15));

        return response()->json([
            'status' => 'success',
            'data' => $codes,
        ]);
    }

    /**
     * Membuat kode undangan baru (bisa kode umum RT atau dikunci ke rumah tertentu).
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:32', 'unique:invitation_codes,code'],
            'description' => ['required', 'string', 'max:255'],
            'household_id' => ['nullable', 'integer', 'exists:households,id'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]);

        $generatedCode = !empty($validated['code'])
            ? strtoupper(trim($validated['code']))
            : 'RT-' . strtoupper(Str::random(6));

        $invitation = InvitationCode::create([
            'code' => $generatedCode,
            'description' => $validated['description'],
            'household_id' => $validated['household_id'] ?? null,
            'max_uses' => $validated['max_uses'] ?? null,
            'used_count' => 0,
            'expires_at' => $validated['expires_at'] ?? null,
            'is_active' => true,
            'created_by' => $request->user()->id,
        ]);

        AuditLogService::record(
            action: 'invitation_code.created',
            auditableType: 'invitation_codes',
            auditableId: $invitation->id,
            description: "Admin membuat kode undangan baru: {$invitation->code}.",
            newValues: $invitation->toArray(),
            request: $request
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Kode undangan berhasil dibuat.',
            'data' => $invitation->load('household:id,house_number,head_of_family_name'),
        ], 201);
    }

    /**
     * Mengaktifkan atau menonaktifkan kode undangan.
     */
    public function toggleStatus(Request $request, InvitationCode $invitationCode): JsonResponse
    {
        $oldStatus = $invitationCode->is_active;
        $invitationCode->update([
            'is_active' => !$oldStatus,
        ]);

        AuditLogService::record(
            action: 'invitation_code.status_toggled',
            auditableType: 'invitation_codes',
            auditableId: $invitationCode->id,
            description: "Admin mengubah status kode undangan {$invitationCode->code} menjadi " . ($invitationCode->is_active ? 'Aktif' : 'Nonaktif') . ".",
            oldValues: ['is_active' => $oldStatus],
            newValues: ['is_active' => $invitationCode->is_active],
            request: $request
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Status kode undangan berhasil diperbarui.',
            'data' => $invitationCode,
        ]);
    }
}
