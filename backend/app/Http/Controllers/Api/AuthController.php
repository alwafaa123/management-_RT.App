<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Household;
use App\Models\InvitationCode;
use App\Models\Notification;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    /**
     * Validasi awal Kode Undangan RT sebelum warga mengisi formulir lengkap.
     */
    public function verifyInvitationCode(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32'],
        ]);

        $invitation = InvitationCode::with('household:id,house_number,block_rt_note,head_of_family_name')
            ->where('code', strtoupper(trim($validated['code'])))
            ->first();

        if (!$invitation || !$invitation->isValidForUse()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Kode undangan tidak valid, sudah kedaluwarsa, atau kuota penggunaannya telah habis.',
            ], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Kode undangan valid.',
            'data' => [
                'code' => $invitation->code,
                'description' => $invitation->description,
                'locked_household' => $invitation->household,
            ],
        ]);
    }

    /**
     * Registrasi Akun Warga Baru menggunakan Kode Undangan RT.
     * Menempatkan status akun pada 'pending' hingga disetujui Admin.
     */
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'invitation_code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:150', 'unique:users,email'],
            'phone_number' => ['required', 'string', 'max:25', 'unique:users,phone_number'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'house_number' => ['required', 'string', 'max:20'],
            'block_rt_note' => ['nullable', 'string', 'max:100'],
            'head_of_family_name' => ['required', 'string', 'max:150'],
            'residence_status' => ['required', 'in:tetap,kontrak'],
            'kk_number' => ['required', 'digits:16'],
            'nik_head' => ['required', 'digits:16'],
        ]);

        return DB::transaction(function () use ($validated, $request) {
            // 1. Kunci baris kode undangan dengan lockForUpdate() untuk mencegah race condition kuota
            $invitation = InvitationCode::where('code', strtoupper(trim($validated['invitation_code'])))
                ->lockForUpdate()
                ->first();

            if (!$invitation || !$invitation->isValidForUse()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Kode undangan tidak valid, sudah kedaluwarsa, atau kuota telah habis.',
                ], 422);
            }

            $normalizedHouseNumber = strtoupper(trim($validated['house_number']));
            $kkHash = hash('sha256', $validated['kk_number']);

            // 2. Periksa apakah Nomor KK sudah terdaftar pada rumah lain
            $existingKkHousehold = Household::where('kk_number_hash', $kkHash)
                ->where('house_number', '!=', $normalizedHouseNumber)
                ->first();

            if ($existingKkHousehold) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Nomor KK tersebut sudah terdaftar pada nomor rumah lain di lingkungan RT ini.',
                ], 422);
            }

            // 3. Ambil atau buat data rumah (Household)
            $household = Household::where('house_number', $normalizedHouseNumber)->lockForUpdate()->first();

            if ($household) {
                // Jika kode undangan dikunci untuk rumah tertentu, pastikan cocok
                if ($invitation->household_id !== null && $invitation->household_id !== $household->id) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Kode undangan ini hanya berlaku untuk nomor rumah yang telah ditentukan oleh Admin.',
                    ], 422);
                }

                // Cek apakah rumah ini sudah memiliki akun warga utama yang aktif
                $hasActiveWarga = User::where('household_id', $household->id)
                    ->where('role', 'warga')
                    ->where('account_status', 'active')
                    ->exists();

                if ($hasActiveWarga) {
                    return response()->json([
                        'status' => 'error',
                        'message' => "Rumah nomor {$normalizedHouseNumber} sudah memiliki akun kepala keluarga yang aktif. Satu rumah hanya boleh memiliki satu akun utama aktif.",
                    ], 422);
                }
            } else {
                if ($invitation->household_id !== null) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Nomor rumah tidak sesuai dengan kode undangan khusus yang diberikan.',
                    ], 422);
                }

                $household = Household::create([
                    'house_number' => $normalizedHouseNumber,
                    'block_rt_note' => $validated['block_rt_note'] ?? null,
                    'kk_number_encrypted' => $validated['kk_number'],
                    'nik_head_encrypted' => $validated['nik_head'],
                    'head_of_family_name' => $validated['head_of_family_name'],
                    'residence_status' => $validated['residence_status'],
                    'is_billable' => true,
                ]);
            }

            // 4. Buat akun User dengan status 'pending'
            $user = User::create([
                'household_id' => $household->id,
                'invitation_code_id' => $invitation->id,
                'name' => $validated['name'],
                'email' => strtolower(trim($validated['email'])),
                'phone_number' => trim($validated['phone_number']),
                'password' => $validated['password'], // Otomatis di-hash oleh cast model User
                'role' => 'warga',
                'account_status' => 'pending',
            ]);

            // 5. Tambahkan counter pemakaian kode undangan
            $invitation->increment('used_count');

            // 6. Kirim notifikasi ke seluruh Admin aktif
            $admins = User::where('role', 'admin')->where('account_status', 'active')->get();
            foreach ($admins as $admin) {
                Notification::create([
                    'user_id' => $admin->id,
                    'type' => 'resident_registered',
                    'title' => 'Pendaftaran Warga Baru Menunggu Verifikasi',
                    'message' => "Warga {$user->name} (Rumah {$household->house_number}) telah mendaftar dan menunggu persetujuan Anda.",
                    'reference_type' => 'user',
                    'reference_id' => $user->id,
                    'is_read' => false,
                    'created_at' => now(),
                ]);
            }

            AuditLogService::record(
                action: 'user.registered',
                auditableType: 'users',
                auditableId: $user->id,
                description: "Registrasi warga baru {$user->name} untuk rumah {$household->house_number} (status: pending).",
                newValues: [
                    'name' => $user->name,
                    'email' => $user->email,
                    'house_number' => $household->house_number,
                    'account_status' => 'pending',
                ],
                actorUserId: $user->id,
                request: $request
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Registrasi berhasil dikirim. Akun Anda sedang menunggu persetujuan Admin (Ketua RT/Bendahara).',
                'data' => [
                    'user_id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'house_number' => $household->house_number,
                    'account_status' => $user->account_status,
                ],
            ], 201);
        });
    }

    /**
     * Login untuk Admin & Warga menggunakan Laravel Sanctum Token.
     */
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::with('household:id,house_number,block_rt_note,head_of_family_name,residence_status')
            ->where('email', strtolower(trim($validated['email'])))
            ->first();

        if (!$user || !Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Email atau password yang Anda masukkan salah.',
            ], 401);
        }

        // Cek status akun sebelum menerbitkan token
        if ($user->account_status !== 'active') {
            return response()->json([
                'status' => 'error',
                'account_status' => $user->account_status,
                'message' => match ($user->account_status) {
                    'pending' => 'Akun Anda masih dalam antrean verifikasi Admin RT. Silakan tunggu persetujuan.',
                    'rejected' => 'Pendaftaran akun Anda ditolak oleh Admin RT. Alasan: ' . ($user->rejection_reason ?? '-'),
                    'inactive' => 'Akun Anda saat ini dinonaktifkan oleh Pengurus RT.',
                    default => 'Akun tidak dapat diakses.',
                },
            ], 403);
        }

        $user->update(['last_login_at' => now()]);

        $deviceName = $validated['device_name'] ?? ($request->userAgent() ? substr($request->userAgent(), 0, 100) : 'web-browser');
        $abilities = $user->role === 'admin' ? ['role:admin'] : ['role:warga'];
        $token = $user->createToken($deviceName, $abilities)->plainTextToken;

        AuditLogService::record(
            action: 'user.login',
            auditableType: 'users',
            auditableId: $user->id,
            description: "Pengguna {$user->name} ({$user->role}) berhasil login.",
            actorUserId: $user->id,
            request: $request
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Login berhasil.',
            'data' => [
                'token' => $token,
                'token_type' => 'Bearer',
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone_number' => $user->phone_number,
                    'role' => $user->role,
                    'admin_title' => $user->admin_title,
                    'account_status' => $user->account_status,
                    'household' => $user->household,
                ],
            ],
        ]);
    }

    /**
     * Mengambil profil pengguna yang sedang login.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('household:id,house_number,block_rt_note,head_of_family_name,residence_status,is_billable');

        return response()->json([
            'status' => 'success',
            'data' => $user,
        ]);
    }

    /**
     * Logout dan mencabut token akses saat ini.
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user && $user->currentAccessToken()) {
            $user->currentAccessToken()->delete();
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Berhasil logout.',
        ]);
    }
}
