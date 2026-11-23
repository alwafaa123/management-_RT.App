<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsActive
{
    /**
     * Memastikan akun pengguna berstatus 'active'.
     * Jika warga belum disetujui (pending/rejected/inactive), blokir akses & cabut token.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'status' => 'error',
                'message' => 'Tidak terautentikasi. Silakan login terlebih dahulu.',
            ], 401);
        }

        if ($user->account_status !== 'active') {
            // Cabut token aktif jika akun dinonaktifkan di tengah sesi
            if ($user->currentAccessToken()) {
                $user->currentAccessToken()->delete();
            }

            return response()->json([
                'status' => 'error',
                'account_status' => $user->account_status,
                'message' => match ($user->account_status) {
                    'pending' => 'Akun Anda masih menunggu verifikasi dan persetujuan Pengurus RT.',
                    'rejected' => 'Pendaftaran akun Anda ditolak: ' . ($user->rejection_reason ?? 'Data tidak sesuai.'),
                    'inactive' => 'Akun Anda telah dinonaktifkan oleh Pengurus RT.',
                    default => 'Akun Anda tidak aktif.',
                },
            ], 403);
        }

        // Validasi tambahan sesuai aturan bisnis: Warga aktif wajib terhubung ke data rumah (household_id)
        if ($user->role === 'warga' && $user->household_id === null) {
            return response()->json([
                'status' => 'error',
                'message' => 'Akun warga tidak valid karena belum terhubung dengan data rumah (KK).',
            ], 403);
        }

        return $next($request);
    }
}
