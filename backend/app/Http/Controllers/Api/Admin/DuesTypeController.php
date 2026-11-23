<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\DuesType;
use App\Models\DuesTypeTarget;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DuesTypeController extends Controller
{
    public function index(): JsonResponse
    {
        $duesTypes = DuesType::with(['creator:id,name,admin_title', 'targets.household:id,house_number,head_of_family_name'])
            ->withCount('bills')
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $duesTypes,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150', 'unique:dues_types,name'],
            'description' => ['nullable', 'string'],
            'default_amount' => ['required', 'numeric', 'min:1000'],
            'billing_cycle' => ['required', 'in:monthly,yearly,one_time'],
            'due_day_of_month' => ['nullable', 'integer', 'min:1', 'max:28'],
            'target_scope' => ['required', 'in:all_active,selected_households'],
            'auto_generate' => ['required', 'boolean'],
            'apply_to_new_households' => ['required', 'boolean'],
            'target_households' => ['required_if:target_scope,selected_households', 'array'],
            'target_households.*.household_id' => ['required_with:target_households', 'integer', 'exists:households,id'],
            'target_households.*.custom_amount' => ['nullable', 'numeric', 'min:1000'],
        ]);

        return DB::transaction(function () use ($validated, $request) {
            $duesType = DuesType::create([
                'name' => trim($validated['name']),
                'description' => $validated['description'] ?? null,
                'default_amount' => $validated['default_amount'],
                'billing_cycle' => $validated['billing_cycle'],
                'due_day_of_month' => $validated['due_day_of_month'] ?? 10,
                'target_scope' => $validated['target_scope'],
                'auto_generate' => $validated['billing_cycle'] === 'one_time' ? false : $validated['auto_generate'],
                'apply_to_new_households' => $validated['apply_to_new_households'],
                'is_active' => true,
                'created_by' => $request->user()->id,
            ]);

            if ($validated['target_scope'] === 'selected_households' && !empty($validated['target_households'])) {
                foreach ($validated['target_households'] as $target) {
                    DuesTypeTarget::create([
                        'dues_type_id' => $duesType->id,
                        'household_id' => $target['household_id'],
                        'custom_amount' => $target['custom_amount'] ?? null,
                        'is_active' => true,
                    ]);
                }
            }

            AuditLogService::record(
                action: 'dues_type.created',
                auditableType: 'dues_types',
                auditableId: $duesType->id,
                description: "Admin membuat jenis iuran baru: {$duesType->name} (Rp " . number_format((float) $duesType->default_amount, 0, ',', '.') . ").",
                newValues: $duesType->toArray(),
                request: $request
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Jenis iuran berhasil dibuat.',
                'data' => $duesType->load('targets.household:id,house_number,head_of_family_name'),
            ], 201);
        });
    }

    /**
     * Mengubah konfigurasi jenis iuran.
     * Perubahan default_amount hanya berlaku untuk tagihan baru di masa depan;
     * nominal pada tagihan lama (dues_bills.amount) tetap terjaga sebagai snapshot historis.
     */
    public function update(Request $request, DuesType $duesType): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('dues_types', 'name')->ignore($duesType->id)],
            'description' => ['nullable', 'string'],
            'default_amount' => ['required', 'numeric', 'min:1000'],
            'due_day_of_month' => ['nullable', 'integer', 'min:1', 'max:28'],
            'target_scope' => ['required', 'in:all_active,selected_households'],
            'auto_generate' => ['required', 'boolean'],
            'apply_to_new_households' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
            'target_households' => ['nullable', 'array'],
            'target_households.*.household_id' => ['required_with:target_households', 'integer', 'exists:households,id'],
            'target_households.*.custom_amount' => ['nullable', 'numeric', 'min:1000'],
        ]);

        return DB::transaction(function () use ($validated, $request, $duesType) {
            $oldValues = $duesType->toArray();

            $duesType->update([
                'name' => trim($validated['name']),
                'description' => $validated['description'] ?? null,
                'default_amount' => $validated['default_amount'],
                'due_day_of_month' => $validated['due_day_of_month'] ?? $duesType->due_day_of_month,
                'target_scope' => $validated['target_scope'],
                'auto_generate' => $duesType->billing_cycle === 'one_time' ? false : $validated['auto_generate'],
                'apply_to_new_households' => $validated['apply_to_new_households'],
                'is_active' => $validated['is_active'],
            ]);

            if ($validated['target_scope'] === 'selected_households' && isset($validated['target_households'])) {
                DuesTypeTarget::where('dues_type_id', $duesType->id)->delete();
                foreach ($validated['target_households'] as $target) {
                    DuesTypeTarget::create([
                        'dues_type_id' => $duesType->id,
                        'household_id' => $target['household_id'],
                        'custom_amount' => $target['custom_amount'] ?? null,
                        'is_active' => true,
                    ]);
                }
            }

            AuditLogService::record(
                action: 'dues_type.updated',
                auditableType: 'dues_types',
                auditableId: $duesType->id,
                description: "Admin memperbarui konfigurasi jenis iuran {$duesType->name}.",
                oldValues: $oldValues,
                newValues: $duesType->fresh()->toArray(),
                request: $request
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Jenis iuran berhasil diperbarui. Tagihan periode sebelumnya tetap menggunakan nominal historis.',
                'data' => $duesType->fresh('targets.household:id,house_number,head_of_family_name'),
            ]);
        });
    }
}
