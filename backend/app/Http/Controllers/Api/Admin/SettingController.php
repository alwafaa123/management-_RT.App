<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SettingController extends Controller
{
    public function index(): JsonResponse
    {
        $settings = AppSetting::orderBy('setting_group')->orderBy('setting_key')->get();

        return response()->json([
            'status' => 'success',
            'data' => $settings,
        ]);
    }

    public function updateBatch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'settings' => ['required', 'array', 'min:1'],
            'settings.*.setting_key' => ['required', 'string', 'exists:app_settings,setting_key'],
            'settings.*.setting_value' => ['nullable', 'string'],
        ]);

        DB::transaction(function () use ($validated, $request) {
            foreach ($validated['settings'] as $item) {
                $setting = AppSetting::where('setting_key', $item['setting_key'])->firstOrFail();

                // Kunci kebijakan pembayaran Full & Exact Payment sesuai keputusan final MVP
                if ($setting->setting_key === 'strict_exact_payment_amount') {
                    continue;
                }

                $oldVal = $setting->setting_value;
                $setting->update([
                    'setting_value' => $item['setting_value'],
                    'updated_by' => $request->user()->id,
                ]);

                AuditLogService::record(
                    action: 'app_setting.updated',
                    auditableType: 'app_settings',
                    auditableId: $setting->id,
                    description: "Admin mengubah pengaturan '{$setting->setting_key}'.",
                    oldValues: ['setting_value' => $oldVal],
                    newValues: ['setting_value' => $item['setting_value']],
                    request: $request
                );
            }
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Pengaturan aplikasi berhasil diperbarui.',
            'data' => AppSetting::orderBy('setting_group')->get(),
        ]);
    }
}
