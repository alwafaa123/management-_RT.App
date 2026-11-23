<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AspirationCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name' => 'Saran dan Masukan Masyarakat', 'slug' => 'saran-dan-masukan-masyarakat', 'description' => 'Usulan umum demi kemajuan dan ketertiban lingkungan RT.', 'display_order' => 1],
            ['name' => 'Keamanan Lingkungan', 'slug' => 'keamanan-lingkungan', 'description' => 'Laporan terkait siskamling, tamu mencurigakan, atau ketertiban lingkungan.', 'display_order' => 2],
            ['name' => 'Kebersihan dan Persampahan', 'slug' => 'kebersihan-dan-persampahan', 'description' => 'Keluhan pengangkutan sampah, saluran drainase tersumbat, atau kerja bakti.', 'display_order' => 3],
            ['name' => 'Infrastruktur Lingkungan', 'slug' => 'infrastruktur-lingkungan', 'description' => 'Laporan jalan lingkungan rusak, lampu penerangan jalan mati, atau selokan.', 'display_order' => 4],
            ['name' => 'Fasilitas Umum', 'slug' => 'fasilitas-umum', 'description' => 'Pemeliharaan pos ronda, balai warga, atau inventaris milik RT.', 'display_order' => 5],
            ['name' => 'Kegiatan dan Sosial Masyarakat', 'slug' => 'kegiatan-dan-sosial-masyarakat', 'description' => 'Usulan kegiatan warga, santunan, pengajian, atau peringatan hari besar.', 'display_order' => 6],
            ['name' => 'Pengaduan Lainnya', 'slug' => 'pengaduan-lainnya', 'description' => 'Laporan atau aspirasi di luar enam kategori utama.', 'display_order' => 7],
        ];

        foreach ($categories as $cat) {
            DB::table('aspiration_categories')->updateOrInsert(
                ['slug' => $cat['slug']],
                array_merge($cat, ['is_active' => true, 'created_at' => now(), 'updated_at' => now()])
            );
        }
    }
}
