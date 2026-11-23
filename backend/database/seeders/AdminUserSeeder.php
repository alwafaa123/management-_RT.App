<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $initialPassword = env('INITIAL_ADMIN_PASSWORD', 'ChangeMeImmediately!2026');

        // Akun Ketua RT
        DB::table('users')->updateOrInsert(
            ['email' => env('INITIAL_KETUA_RT_EMAIL', 'ketua.rt@silatkas.local')],
            [
                'household_id' => null,
                'name' => 'Ketua RT (Admin Utama)',
                'phone_number' => '081100000001',
                'password' => Hash::make($initialPassword),
                'role' => 'admin',
                'admin_title' => 'Ketua RT',
                'account_status' => 'active',
                'approved_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        // Akun Bendahara RT
        DB::table('users')->updateOrInsert(
            ['email' => env('INITIAL_BENDAHARA_EMAIL', 'bendahara.rt@silatkas.local')],
            [
                'household_id' => null,
                'name' => 'Bendahara RT',
                'phone_number' => '081100000002',
                'password' => Hash::make($initialPassword),
                'role' => 'admin',
                'admin_title' => 'Bendahara',
                'account_status' => 'active',
                'approved_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }
}
