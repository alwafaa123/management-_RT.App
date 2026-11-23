<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AppSettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            ['setting_key' => 'rt_name', 'setting_value' => 'RT 01 / RW 01', 'value_type' => 'string', 'setting_group' => 'identity', 'description' => 'Nama identitas lingkungan RT'],
            ['setting_key' => 'bank_name', 'setting_value' => 'Bank BRI', 'value_type' => 'string', 'setting_group' => 'payment_bank', 'description' => 'Nama bank rekening kas RT'],
            ['setting_key' => 'bank_account_number', 'setting_value' => '0000-01-000000-00-0', 'value_type' => 'string', 'setting_group' => 'payment_bank', 'description' => 'Nomor rekening tujuan transfer iuran'],
            ['setting_key' => 'bank_account_holder', 'setting_value' => 'Kas RT 01', 'value_type' => 'string', 'setting_group' => 'payment_bank', 'description' => 'Nama pemilik rekening kas RT'],
            ['setting_key' => 'receipt_prefix', 'setting_value' => 'KWT/RT01', 'value_type' => 'string', 'setting_group' => 'receipt_config', 'description' => 'Prefix nomor kwitansi digital'],
            ['setting_key' => 'strict_exact_payment_amount', 'setting_value' => 'true', 'value_type' => 'boolean', 'setting_group' => 'billing_config', 'description' => 'Wajib bayar penuh sesuai nominal tagihan (Full & Exact Payment)'],
        ];

        foreach ($settings as $setting) {
            DB::table('app_settings')->updateOrInsert(
                ['setting_key' => $setting['setting_key']],
                array_merge($setting, ['created_at' => now(), 'updated_at' => now()])
            );
        }
    }
}
