<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CashCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            // Kategori Pemasukan (income)
            ['name' => 'Pemasukan Iuran Warga (Otomatis)', 'type' => 'income', 'code' => 'INC_DUES', 'is_system_locked' => true, 'is_active' => true],
            ['name' => 'Donasi & Sumbangan Warga', 'type' => 'income', 'code' => 'INC_DONATION', 'is_system_locked' => false, 'is_active' => true],
            ['name' => 'Bantuan Operasional Desa/Kelurahan', 'type' => 'income', 'code' => 'INC_GOV_AID', 'is_system_locked' => false, 'is_active' => true],
            ['name' => 'Pemasukan Lainnya', 'type' => 'income', 'code' => 'INC_OTHER', 'is_system_locked' => false, 'is_active' => true],

            // Kategori Pengeluaran (expense)
            ['name' => 'Kebersihan & Pengangkutan Sampah', 'type' => 'expense', 'code' => 'EXP_CLEANING', 'is_system_locked' => false, 'is_active' => true],
            ['name' => 'Keamanan & Operasional Pos Ronda', 'type' => 'expense', 'code' => 'EXP_SECURITY', 'is_system_locked' => false, 'is_active' => true],
            ['name' => 'Perbaikan Infrastruktur & Lampu Jalan', 'type' => 'expense', 'code' => 'EXP_INFRA', 'is_system_locked' => false, 'is_active' => true],
            ['name' => 'Kegiatan Sosial & Kemasyarakatan', 'type' => 'expense', 'code' => 'EXP_SOCIAL', 'is_system_locked' => false, 'is_active' => true],
            ['name' => 'Administrasi & Kesekretariatan RT', 'type' => 'expense', 'code' => 'EXP_ADMIN', 'is_system_locked' => false, 'is_active' => true],
        ];

        foreach ($categories as $category) {
            DB::table('cash_transaction_categories')->updateOrInsert(
                ['code' => $category['code']],
                array_merge($category, ['created_at' => now(), 'updated_at' => now()])
            );
        }
    }
}
