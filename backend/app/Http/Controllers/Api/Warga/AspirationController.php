<?php

namespace App\Http\Controllers\Api\Warga;

use App\Http\Controllers\Controller;
use App\Models\Aspiration;
use App\Models\AspirationCategory;
use App\Models\AspirationHistory;
use App\Models\Notification;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AspirationController extends Controller
{
    /**
     * Mengambil daftar 7 kategori aspirasi aktif.
     */
    public function categories(): JsonResponse
    {
        $categories = AspirationCategory::where('is_active', true)
            ->orderBy('display_order')
            ->get(['id', 'name', 'slug', 'description', 'display_order']);

        return response()->json([
            'status' => 'success',
            'data' => $categories,
        ]);
    }

    /**
     * Menampilkan daftar aspirasi masyarakat.
     * Sesuai keputusan final pemilik proyek:
     * - Identitas pelapor (nama & nomor rumah) terlihat oleh seluruh warga yang telah terverifikasi.
     * - Tidak ada fitur anonim.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Aspiration::with([
            'category:id,name,slug',
            'reporter:id,name',
            'household:id,house_number,block_rt_note,head_of_family_name',
            'handler:id,name,admin_title',
        ]);

        if ($request->boolean('mine_only')) {
            $query->where('user_id', $request->user()->id);
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->integer('category_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('submission_type')) {
            $query->where('submission_type', $request->string('submission_type'));
        }

        $aspirations = $query->orderByDesc('created_at')
            ->paginate($request->integer('per_page', 15));

        return response()->json([
            'status' => 'success',
            'data' => $aspirations,
        ]);
    }

    /**
     * Melihat detail satu laporan aspirasi beserta seluruh log riwayat penanganannya.
     */
    public function show(Aspiration $aspiration): JsonResponse
    {
        $aspiration->load([
            'category:id,name,slug',
            'reporter:id,name',
            'household:id,house_number,block_rt_note,head_of_family_name',
            'handler:id,name,admin_title',
            'histories.actor:id,name,role,admin_title',
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $aspiration,
        ]);
    }

    /**
     * Mengirim laporan aspirasi, kritik, saran, usulan, atau pengaduan baru oleh Warga.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'category_id' => ['required', 'integer', 'exists:aspiration_categories,id'],
            'submission_type' => ['required', 'in:aspirasi,kritik,saran,usulan,pengaduan'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string', 'min:10'],
            'location_detail' => ['nullable', 'string', 'max:255'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:5120'],
        ]);

        return DB::transaction(function () use ($request, $user, $validated) {
            $photoPath = null;
            $photoOriginalName = null;
            $photoMimeType = null;
            $photoFileSize = null;

            if ($request->hasFile('photo')) {
                $file = $request->file('photo');
                $yearMonth = now()->format('Ym');
                $photoPath = $file->store("aspiration_photos/{$yearMonth}", 'local');
                $photoOriginalName = $file->getClientOriginalName();
                $photoMimeType = $file->getClientMimeType();
                $photoFileSize = $file->getSize();
            }

            $ticketNumber = sprintf(
                'ASP/%s/U%03d-%s',
                now()->format('Ym'),
                $user->id,
                strtoupper(substr(uniqid(), -5))
            );

            $aspiration = Aspiration::create([
                'ticket_number' => $ticketNumber,
                'user_id' => $user->id,
                'household_id' => $user->household_id,
                'category_id' => $validated['category_id'],
                'submission_type' => $validated['submission_type'],
                'title' => trim($validated['title']),
                'description' => trim($validated['description']),
                'location_detail' => $validated['location_detail'] ?? null,
                'photo_file_path' => $photoPath,
                'photo_original_name' => $photoOriginalName,
                'photo_mime_type' => $photoMimeType,
                'photo_file_size' => $photoFileSize,
                'status' => 'diajukan',
            ]);

            // Catat riwayat awal status 'diajukan'
            AspirationHistory::create([
                'aspiration_id' => $aspiration->id,
                'changed_by' => $user->id,
                'old_status' => null,
                'new_status' => 'diajukan',
                'response_note' => 'Laporan diajukan oleh warga.',
                'created_at' => now(),
            ]);

            // Kirim notifikasi ke seluruh Admin aktif
            $admins = User::where('role', 'admin')->where('account_status', 'active')->get();
            foreach ($admins as $admin) {
                Notification::create([
                    'user_id' => $admin->id,
                    'type' => 'aspiration_submitted',
                    'title' => 'Aspirasi / Pengaduan Warga Baru',
                    'message' => "Warga {$user->name} mengirim {$aspiration->submission_type} ({$aspiration->ticket_number}): {$aspiration->title}",
                    'reference_type' => 'aspiration',
                    'reference_id' => $aspiration->id,
                    'is_read' => false,
                    'created_at' => now(),
                ]);
            }

            AuditLogService::record(
                action: 'aspiration.created',
                auditableType: 'aspirations',
                auditableId: $aspiration->id,
                description: "Warga {$user->name} mengajukan aspirasi {$aspiration->ticket_number}: {$aspiration->title}.",
                newValues: [
                    'ticket_number' => $aspiration->ticket_number,
                    'submission_type' => $aspiration->submission_type,
                    'category_id' => $aspiration->category_id,
                    'status' => 'diajukan',
                ],
                actorUserId: $user->id,
                request: $request
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Aspirasi Anda berhasil dikirim dan telah tercatat untuk ditindaklanjuti Pengurus RT.',
                'data' => $aspiration->load([
                    'category:id,name',
                    'reporter:id,name',
                    'household:id,house_number,head_of_family_name',
                ]),
            ], 201);
        });
    }
}
