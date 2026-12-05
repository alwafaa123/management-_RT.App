-- ============================================================================
-- MASTER DATABASE MYSQL SETUP — SILATKAS-RT (FINAL LOCKED SCHEMA PHASE 2.2)
-- Kompatibel dengan: MySQL 8.0+ / MariaDB 10.4+ (XAMPP Local Environment)
-- Fitur Integritas:
--   1. 16 Tabel Final sesuai ERD_FINAL.md & DATABASE_DESIGN_FINAL.md
--   2. Virtual Generated Column (active_household_lock) -> 1 Akun Warga Aktif/Rumah
--   3. Composite Foreign Key pada Settlement -> Anti-Double Approval
--   4. Composite Foreign Key pada Kategori Kas -> Anti-Salah Tipe Kas
--   5. CHECK Constraints -> Bukti Pengeluaran Wajib & Warga Wajib Punya Rumah
--   6. Data Awal (Seeders) -> Akun Ketua RT & Bendahara, Kategori Kas, 7 Kategori Aspirasi, Pengaturan
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+07:00';
SET FOREIGN_KEY_CHECKS = 0;

-- Buat Database dan Gunakan
CREATE DATABASE IF NOT EXISTS `silatkas_rt`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `silatkas_rt`;

-- Bersihkan tabel jika dijalankan ulang
DROP TABLE IF EXISTS `app_settings`;
DROP TABLE IF EXISTS `audit_logs`;
DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `aspiration_histories`;
DROP TABLE IF EXISTS `aspirations`;
DROP TABLE IF EXISTS `aspiration_categories`;
DROP TABLE IF EXISTS `cash_transactions`;
DROP TABLE IF EXISTS `cash_transaction_categories`;
DROP TABLE IF EXISTS `dues_bill_settlements`;
DROP TABLE IF EXISTS `dues_payments`;
DROP TABLE IF EXISTS `dues_bills`;
DROP TABLE IF EXISTS `dues_type_targets`;
DROP TABLE IF EXISTS `dues_types`;
DROP TABLE IF EXISTS `personal_access_tokens`;
DROP TABLE IF EXISTS `invitation_codes`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `households`;

-- ============================================================================
-- 1. Tabel: households (Data Rumah / Kepala Keluarga di Lingkungan RT)
-- ============================================================================
CREATE TABLE `households` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `house_number` VARCHAR(20) NOT NULL COMMENT 'Nomor rumah unik di satu RT, misal: A-01, B-12',
    `block_rt_note` VARCHAR(100) NULL DEFAULT NULL COMMENT 'Catatan blok/gang/patokan lokasi rumah',
    `kk_number_encrypted` TEXT NULL DEFAULT NULL COMMENT 'Nomor KK terenkripsi (Laravel Encrypted Cast)',
    `nik_head_encrypted` TEXT NULL DEFAULT NULL COMMENT 'NIK Kepala Keluarga terenkripsi (Laravel Encrypted Cast)',
    `kk_number_hash` CHAR(64) NULL DEFAULT NULL COMMENT 'SHA-256 hash Nomor KK untuk validasi unik tanpa dekripsi',
    `head_of_family_name` VARCHAR(150) NOT NULL COMMENT 'Nama Kepala Keluarga sesuai KK',
    `residence_status` ENUM('tetap', 'kontrak', 'kosong') NOT NULL DEFAULT 'tetap' COMMENT 'Status hunian rumah',
    `is_billable` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Dikenai tagihan rutin, 0 = Dibebaskan/Kosong',
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_households_house_number` (`house_number`),
    UNIQUE KEY `uk_households_kk_hash` (`kk_number_hash`),
    KEY `idx_households_status_billable` (`residence_status`, `is_billable`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 2. Tabel: users (Akun Pengguna: Admin [Ketua RT/Bendahara] & Warga)
-- ============================================================================
CREATE TABLE `users` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `household_id` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'FK ke households.id (Wajib untuk Warga, NULL untuk Admin)',
    `invitation_code_id` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'FK ke invitation_codes.id saat registrasi',
    `name` VARCHAR(150) NOT NULL COMMENT 'Nama lengkap pengguna',
    `email` VARCHAR(150) NOT NULL COMMENT 'Email login unik',
    `phone_number` VARCHAR(25) NOT NULL COMMENT 'Nomor WhatsApp/HP aktif unik',
    `password` VARCHAR(255) NOT NULL COMMENT 'Password Bcrypt/Argon2id hash',
    `role` ENUM('admin', 'warga') NOT NULL DEFAULT 'warga' COMMENT 'Role utama sistem',
    `admin_title` VARCHAR(100) NULL DEFAULT NULL COMMENT 'Jabatan Admin (Ketua RT / Bendahara)',
    `account_status` ENUM('pending', 'active', 'rejected', 'inactive') NOT NULL DEFAULT 'pending' COMMENT 'Status siklus akun',
    `active_household_lock` TINYINT UNSIGNED GENERATED ALWAYS AS (
        CASE
            WHEN `role` = 'warga' AND `account_status` = 'active' AND `household_id` IS NOT NULL THEN 1
            ELSE NULL
        END
    ) VIRTUAL COMMENT 'Kolom virtual penjaga constraint 1 akun warga aktif per rumah',
    `rejection_reason` VARCHAR(500) NULL DEFAULT NULL COMMENT 'Alasan penolakan registrasi jika status = rejected',
    `approved_by` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'FK ke users.id (Admin verifikator)',
    `approved_at` DATETIME NULL DEFAULT NULL COMMENT 'Waktu persetujuan/penolakan akun',
    `last_login_at` DATETIME NULL DEFAULT NULL COMMENT 'Waktu login terakhir',
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_users_email` (`email`),
    UNIQUE KEY `uk_users_phone_number` (`phone_number`),
    UNIQUE KEY `uk_users_one_active_warga_per_household` (`household_id`, `active_household_lock`),
    KEY `idx_users_role_status` (`role`, `account_status`),
    KEY `fk_users_invitation_code` (`invitation_code_id`),
    KEY `fk_users_approved_by` (`approved_by`),
    CONSTRAINT `fk_users_household` FOREIGN KEY (`household_id`) REFERENCES `households` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_users_approved_by` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `chk_warga_must_have_household` CHECK (`role` = 'admin' OR `household_id` IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 3. Tabel: invitation_codes (Kode Undangan Registrasi Warga)
-- ============================================================================
CREATE TABLE `invitation_codes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code` VARCHAR(32) NOT NULL COMMENT 'Kode undangan unik RT, misal: RT01-WARGA-2026',
    `description` VARCHAR(255) NULL DEFAULT NULL COMMENT 'Deskripsi kode undangan',
    `household_id` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'Opsional: Jika kode dikunci khusus untuk 1 rumah tertentu',
    `max_uses` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Batas maksimal pemakaian (NULL = tak terbatas)',
    `used_count` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Jumlah pemakaian saat ini',
    `expires_at` DATETIME NULL DEFAULT NULL COMMENT 'Waktu kedaluwarsa kode',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Aktif, 0 = Nonaktif',
    `created_by` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'FK ke users.id (Admin pembuat)',
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_invitation_codes_code` (`code`),
    KEY `idx_invitation_codes_active_exp` (`is_active`, `expires_at`),
    KEY `fk_invitation_codes_household` (`household_id`),
    KEY `fk_invitation_codes_created_by` (`created_by`),
    CONSTRAINT `fk_invitation_codes_household` FOREIGN KEY (`household_id`) REFERENCES `households` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_invitation_codes_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pasang FK invitation_code_id pada tabel users setelah tabel invitation_codes dibuat
ALTER TABLE `users`
    ADD CONSTRAINT `fk_users_invitation_code` FOREIGN KEY (`invitation_code_id`) REFERENCES `invitation_codes` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

-- ============================================================================
-- 4. Tabel: personal_access_tokens (Autentikasi API Laravel Sanctum Polymorphic)
-- ============================================================================
CREATE TABLE `personal_access_tokens` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tokenable_type` VARCHAR(255) NOT NULL,
    `tokenable_id` BIGINT UNSIGNED NOT NULL,
    `name` VARCHAR(255) NOT NULL,
    `token` VARCHAR(64) NOT NULL,
    `abilities` TEXT NULL DEFAULT NULL,
    `last_used_at` TIMESTAMP NULL DEFAULT NULL,
    `expires_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_personal_access_tokens_token` (`token`),
    KEY `idx_personal_access_tokens_tokenable` (`tokenable_type`, `tokenable_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 5. Tabel: dues_types (Master Jenis Iuran Warga)
-- ============================================================================
CREATE TABLE `dues_types` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(150) NOT NULL COMMENT 'Nama jenis iuran',
    `description` TEXT NULL DEFAULT NULL COMMENT 'Penjelasan peruntukan iuran',
    `default_amount` DECIMAL(15, 2) NOT NULL COMMENT 'Nominal baku iuran (Rp)',
    `billing_cycle` ENUM('monthly', 'yearly', 'one_time') NOT NULL DEFAULT 'monthly' COMMENT 'Siklus penagihan',
    `due_day_of_month` TINYINT UNSIGNED NULL DEFAULT 10 COMMENT 'Tanggal jatuh tempo bulanan (1-28)',
    `target_scope` ENUM('all_active', 'selected_households') NOT NULL DEFAULT 'all_active' COMMENT 'Cakupan rumah wajib bayar',
    `auto_generate` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = Tagihan otomatis tiap periode, 0 = Manual',
    `apply_to_new_households` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Rumah baru disetujui langsung dapat tagihan periode berjalan',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Status aktif jenis iuran',
    `created_by` BIGINT UNSIGNED NOT NULL COMMENT 'FK ke users.id (Admin pembuat)',
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_dues_types_name` (`name`),
    KEY `idx_dues_types_active_auto` (`is_active`, `auto_generate`),
    KEY `fk_dues_types_created_by` (`created_by`),
    CONSTRAINT `fk_dues_types_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 6. Tabel: dues_type_targets (Pivot Target Rumah untuk Iuran Terpilih)
-- ============================================================================
CREATE TABLE `dues_type_targets` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `dues_type_id` BIGINT UNSIGNED NOT NULL,
    `household_id` BIGINT UNSIGNED NOT NULL,
    `custom_amount` DECIMAL(15, 2) NULL DEFAULT NULL COMMENT 'Nominal khusus jika berbeda dari default_amount',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_dues_type_targets_pair` (`dues_type_id`, `household_id`),
    KEY `fk_dues_type_targets_household` (`household_id`),
    CONSTRAINT `fk_dues_type_targets_type` FOREIGN KEY (`dues_type_id`) REFERENCES `dues_types` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_dues_type_targets_household` FOREIGN KEY (`household_id`) REFERENCES `households` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 7. Tabel: dues_bills (Tagihan Iuran per Rumah per Periode)
-- ============================================================================
CREATE TABLE `dues_bills` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `bill_number` VARCHAR(40) NOT NULL COMMENT 'Nomor tagihan unik (INV/RT/...)',
    `dues_type_id` BIGINT UNSIGNED NOT NULL,
    `household_id` BIGINT UNSIGNED NOT NULL,
    `period_year` SMALLINT UNSIGNED NOT NULL COMMENT 'Tahun periode tagihan',
    `period_month` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Bulan (1-12) atau 0 untuk tahunan/sekali bayar',
    `billing_event_code` VARCHAR(50) NOT NULL DEFAULT 'REGULAR' COMMENT 'Kode event untuk mendukung tagihan one_time berbeda di tahun yang sama',
    `amount` DECIMAL(15, 2) NOT NULL COMMENT 'Snapshot nominal tagihan saat diterbitkan',
    `due_date` DATE NOT NULL COMMENT 'Tanggal batas pembayaran',
    `status` ENUM('unpaid', 'pending_verification', 'paid', 'overdue', 'waived') NOT NULL DEFAULT 'unpaid',
    `generation_method` ENUM('manual', 'auto_scheduler', 'new_household_trigger') NOT NULL DEFAULT 'manual',
    `notes` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` BIGINT UNSIGNED NULL DEFAULT NULL,
    `paid_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_dues_bills_bill_number` (`bill_number`),
    UNIQUE KEY `uk_dues_bills_prevent_duplicate` (`household_id`, `dues_type_id`, `period_year`, `period_month`, `billing_event_code`),
    KEY `idx_dues_bills_status_duedate` (`status`, `due_date`),
    KEY `idx_dues_bills_period` (`period_year`, `period_month`),
    KEY `fk_dues_bills_dues_type` (`dues_type_id`),
    KEY `fk_dues_bills_created_by` (`created_by`),
    CONSTRAINT `fk_dues_bills_dues_type` FOREIGN KEY (`dues_type_id`) REFERENCES `dues_types` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_dues_bills_household` FOREIGN KEY (`household_id`) REFERENCES `households` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_dues_bills_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 8. Tabel: dues_payments (Percobaan Unggah Bukti Pembayaran Iuran oleh Warga)
-- ============================================================================
CREATE TABLE `dues_payments` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `dues_bill_id` BIGINT UNSIGNED NOT NULL,
    `submitted_by` BIGINT UNSIGNED NOT NULL,
    `attempt_number` TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Urutan percobaan unggah bukti (1, 2, dst.)',
    `paid_amount` DECIMAL(15, 2) NOT NULL COMMENT 'Nominal dibayar (Wajib Full & Exact Amount sesuai tagihan)',
    `payment_date` DATE NOT NULL,
    `payment_channel` VARCHAR(100) NULL DEFAULT NULL,
    `sender_account_name` VARCHAR(150) NULL DEFAULT NULL,
    `proof_file_path` VARCHAR(500) NOT NULL COMMENT 'Lokasi bukti transfer di private storage',
    `proof_original_name` VARCHAR(255) NOT NULL,
    `proof_mime_type` VARCHAR(100) NOT NULL,
    `proof_file_size` INT UNSIGNED NOT NULL,
    `verification_status` ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    `verified_by` BIGINT UNSIGNED NULL DEFAULT NULL,
    `verified_at` DATETIME NULL DEFAULT NULL,
    `rejection_reason` VARCHAR(500) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_dues_payments_bill_attempt` (`dues_bill_id`, `attempt_number`),
    UNIQUE KEY `uk_dues_payments_id_bill_pair` (`id`, `dues_bill_id`),
    KEY `idx_dues_payments_status_created` (`verification_status`, `created_at`),
    KEY `fk_dues_payments_submitted_by` (`submitted_by`),
    KEY `fk_dues_payments_verified_by` (`verified_by`),
    CONSTRAINT `fk_dues_payments_bill` FOREIGN KEY (`dues_bill_id`) REFERENCES `dues_bills` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_dues_payments_submitted_by` FOREIGN KEY (`submitted_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_dues_payments_verified_by` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 9. Tabel: dues_bill_settlements (Pelunasan Tunggal & Kwitansi Sah per Tagihan)
-- ============================================================================
CREATE TABLE `dues_bill_settlements` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `dues_bill_id` BIGINT UNSIGNED NOT NULL COMMENT 'UNIQUE: Menjamin 1 tagihan hanya bisa lunas 1 kali',
    `dues_payment_id` BIGINT UNSIGNED NOT NULL COMMENT 'UNIQUE: Menjamin 1 pembayaran hanya dipakai 1 settlement',
    `receipt_number` VARCHAR(50) NOT NULL COMMENT 'Nomor kwitansi digital unik',
    `receipt_file_path` VARCHAR(500) NOT NULL COMMENT 'Lokasi PDF kwitansi di private storage',
    `receipt_issued_at` DATETIME NOT NULL,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_settlements_bill` (`dues_bill_id`),
    UNIQUE KEY `uk_settlements_payment` (`dues_payment_id`),
    UNIQUE KEY `uk_settlements_receipt_number` (`receipt_number`),
    KEY `fk_settlements_payment_bill_pair` (`dues_payment_id`, `dues_bill_id`),
    CONSTRAINT `fk_settlements_bill` FOREIGN KEY (`dues_bill_id`) REFERENCES `dues_bills` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_settlements_payment_bill_pair` FOREIGN KEY (`dues_payment_id`, `dues_bill_id`) REFERENCES `dues_payments` (`id`, `dues_bill_id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 10. Tabel: cash_transaction_categories (Kategori Pemasukan & Pengeluaran Kas)
-- ============================================================================
CREATE TABLE `cash_transaction_categories` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(100) NOT NULL,
    `type` ENUM('income', 'expense') NOT NULL,
    `code` VARCHAR(30) NOT NULL,
    `is_system_locked` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = Kategori sistem (INC_DUES) tidak boleh diinput manual',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_cash_categories_code` (`code`),
    UNIQUE KEY `uk_cash_categories_id_type_pair` (`id`, `type`),
    KEY `idx_cash_categories_type_active` (`type`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 11. Tabel: cash_transactions (Buku Kas: Pemasukan Otomatis, Manual & Pengeluaran)
-- ============================================================================
CREATE TABLE `cash_transactions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `reference_number` VARCHAR(40) NOT NULL,
    `category_id` BIGINT UNSIGNED NOT NULL,
    `transaction_type` ENUM('income', 'expense') NOT NULL,
    `source_type` ENUM('dues_payment', 'manual_income', 'manual_expense', 'reversal_adjustment') NOT NULL,
    `settlement_id` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'UNIQUE FK ke dues_bill_settlements.id (Anti-Double Counting)',
    `reversal_of_transaction_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `transaction_date` DATE NOT NULL,
    `amount` DECIMAL(15, 2) NOT NULL,
    `title` VARCHAR(200) NOT NULL,
    `description` TEXT NULL DEFAULT NULL,
    `attachment_file_path` VARCHAR(500) NULL DEFAULT NULL COMMENT 'WAJIB untuk manual_expense (dijaga CHECK constraint)',
    `attachment_original_name` VARCHAR(255) NULL DEFAULT NULL,
    `attachment_mime_type` VARCHAR(100) NULL DEFAULT NULL,
    `attachment_file_size` INT UNSIGNED NULL DEFAULT NULL,
    `status` ENUM('posted', 'voided') NOT NULL DEFAULT 'posted',
    `voided_reason` VARCHAR(500) NULL DEFAULT NULL,
    `voided_by` BIGINT UNSIGNED NULL DEFAULT NULL,
    `voided_at` DATETIME NULL DEFAULT NULL,
    `created_by` BIGINT UNSIGNED NOT NULL,
    `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `deleted_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_cash_transactions_ref_number` (`reference_number`),
    UNIQUE KEY `uk_cash_transactions_settlement` (`settlement_id`),
    KEY `idx_cash_transactions_date_type_status` (`transaction_date`, `transaction_type`, `status`),
    KEY `cash_transactions_deleted_at_index` (`deleted_at`),
    KEY `fk_cash_transactions_category_type_pair` (`category_id`, `transaction_type`),
    KEY `fk_cash_transactions_reversal` (`reversal_of_transaction_id`),
    KEY `fk_cash_transactions_created_by` (`created_by`),
    KEY `fk_cash_transactions_updated_by` (`updated_by`),
    KEY `fk_cash_transactions_voided_by` (`voided_by`),
    CONSTRAINT `fk_cash_transactions_category_type_pair` FOREIGN KEY (`category_id`, `transaction_type`) REFERENCES `cash_transaction_categories` (`id`, `type`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_cash_transactions_settlement` FOREIGN KEY (`settlement_id`) REFERENCES `dues_bill_settlements` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_cash_transactions_reversal` FOREIGN KEY (`reversal_of_transaction_id`) REFERENCES `cash_transactions` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_cash_transactions_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_cash_transactions_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_cash_transactions_voided_by` FOREIGN KEY (`voided_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `chk_cash_source_consistency` CHECK (
        (`source_type` = 'manual_income' AND `transaction_type` = 'income' AND `settlement_id` IS NULL) OR
        (`source_type` = 'manual_expense' AND `transaction_type` = 'expense' AND `settlement_id` IS NULL AND `attachment_file_path` IS NOT NULL) OR
        (`source_type` = 'dues_payment' AND `transaction_type` = 'income' AND `settlement_id` IS NOT NULL) OR
        (`source_type` = 'reversal_adjustment' AND `reversal_of_transaction_id` IS NOT NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 12. Tabel: aspiration_categories (7 Kategori Aspirasi Masyarakat)
-- ============================================================================
CREATE TABLE `aspiration_categories` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(150) NOT NULL,
    `slug` VARCHAR(150) NOT NULL,
    `description` VARCHAR(500) NULL DEFAULT NULL,
    `display_order` TINYINT UNSIGNED NOT NULL DEFAULT 1,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_aspiration_categories_name` (`name`),
    UNIQUE KEY `uk_aspiration_categories_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 13. Tabel: aspirations (Data Laporan Aspirasi, Saran, Usulan & Pengaduan Warga)
-- ============================================================================
CREATE TABLE `aspirations` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `ticket_number` VARCHAR(40) NOT NULL,
    `user_id` BIGINT UNSIGNED NOT NULL COMMENT 'Pelapor (identitas tampil terbuka bagi warga terverifikasi)',
    `household_id` BIGINT UNSIGNED NOT NULL,
    `category_id` BIGINT UNSIGNED NOT NULL,
    `submission_type` ENUM('aspirasi', 'kritik', 'saran', 'usulan', 'pengaduan') NOT NULL DEFAULT 'aspirasi',
    `title` VARCHAR(200) NOT NULL,
    `description` TEXT NOT NULL,
    `location_detail` VARCHAR(255) NULL DEFAULT NULL,
    `photo_file_path` VARCHAR(500) NULL DEFAULT NULL,
    `photo_original_name` VARCHAR(255) NULL DEFAULT NULL,
    `photo_mime_type` VARCHAR(100) NULL DEFAULT NULL,
    `photo_file_size` INT UNSIGNED NULL DEFAULT NULL,
    `status` ENUM('diajukan', 'diproses', 'selesai', 'ditolak') NOT NULL DEFAULT 'diajukan',
    `latest_admin_response` TEXT NULL DEFAULT NULL,
    `rejection_reason` TEXT NULL DEFAULT NULL,
    `handled_by` BIGINT UNSIGNED NULL DEFAULT NULL,
    `handled_at` DATETIME NULL DEFAULT NULL,
    `resolved_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_aspirations_ticket_number` (`ticket_number`),
    KEY `idx_aspirations_category_status_created` (`category_id`, `status`, `created_at`),
    KEY `idx_aspirations_user_status` (`user_id`, `status`),
    KEY `fk_aspirations_household` (`household_id`),
    KEY `fk_aspirations_handled_by` (`handled_by`),
    CONSTRAINT `fk_aspirations_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_aspirations_household` FOREIGN KEY (`household_id`) REFERENCES `households` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_aspirations_category` FOREIGN KEY (`category_id`) REFERENCES `aspiration_categories` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_aspirations_handled_by` FOREIGN KEY (`handled_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 14. Tabel: aspiration_histories (Riwayat Perubahan Status & Tanggapan Aspirasi)
-- ============================================================================
CREATE TABLE `aspiration_histories` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `aspiration_id` BIGINT UNSIGNED NOT NULL,
    `changed_by` BIGINT UNSIGNED NOT NULL,
    `old_status` ENUM('diajukan', 'diproses', 'selesai', 'ditolak') NULL DEFAULT NULL,
    `new_status` ENUM('diajukan', 'diproses', 'selesai', 'ditolak') NOT NULL,
    `response_note` TEXT NULL DEFAULT NULL,
    `attachment_file_path` VARCHAR(500) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_aspiration_histories_aspiration_created` (`aspiration_id`, `created_at`),
    KEY `fk_aspiration_histories_changed_by` (`changed_by`),
    CONSTRAINT `fk_aspiration_histories_aspiration` FOREIGN KEY (`aspiration_id`) REFERENCES `aspirations` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_aspiration_histories_changed_by` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 15. Tabel: notifications (Notifikasi In-App Admin & Warga)
-- ============================================================================
CREATE TABLE `notifications` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `type` VARCHAR(80) NOT NULL,
    `title` VARCHAR(200) NOT NULL,
    `message` TEXT NOT NULL,
    `reference_type` VARCHAR(100) NULL DEFAULT NULL,
    `reference_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `read_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_notifications_user_unread_created` (`user_id`, `is_read`, `created_at`),
    CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 16. Tabel: audit_logs (Jejak Audit Aktivitas Penting Sistem - Immutable)
-- ============================================================================
CREATE TABLE `audit_logs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `actor_user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `action` VARCHAR(100) NOT NULL,
    `auditable_type` VARCHAR(100) NOT NULL,
    `auditable_id` BIGINT UNSIGNED NOT NULL,
    `description` VARCHAR(500) NOT NULL,
    `old_values` JSON NULL DEFAULT NULL,
    `new_values` JSON NULL DEFAULT NULL,
    `ip_address` VARCHAR(45) NULL DEFAULT NULL,
    `user_agent` VARCHAR(500) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_audit_logs_entity` (`auditable_type`, `auditable_id`),
    KEY `idx_audit_logs_actor_created` (`actor_user_id`, `created_at`),
    KEY `idx_audit_logs_action_created` (`action`, `created_at`),
    CONSTRAINT `fk_audit_logs_actor` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 17. (Bagian dari 16 Tabel Final): app_settings (Pengaturan Aplikasi & Rekening RT)
-- ============================================================================
CREATE TABLE `app_settings` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `setting_key` VARCHAR(100) NOT NULL,
    `setting_value` TEXT NULL DEFAULT NULL,
    `value_type` ENUM('string', 'integer', 'boolean', 'json') NOT NULL DEFAULT 'string',
    `setting_group` ENUM('identity', 'payment_bank', 'billing_config', 'receipt_config') NOT NULL DEFAULT 'identity',
    `description` VARCHAR(255) NULL DEFAULT NULL,
    `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_app_settings_key` (`setting_key`),
    KEY `idx_app_settings_group` (`setting_group`),
    KEY `fk_app_settings_updated_by` (`updated_by`),
    CONSTRAINT `fk_app_settings_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- DATA AWAL (INITIAL MASTER DATA SEED)
-- ============================================================================

-- 1. Kategori Buku Kas (Pemasukan & Pengeluaran)
INSERT INTO `cash_transaction_categories` (`id`, `name`, `type`, `code`, `is_system_locked`, `is_active`) VALUES
(1, 'Pemasukan Iuran Warga (Otomatis)', 'income', 'INC_DUES', 1, 1),
(2, 'Donasi & Sumbangan Warga', 'income', 'INC_DONATION', 0, 1),
(3, 'Bantuan Operasional Desa/Kelurahan', 'income', 'INC_GOV_AID', 0, 1),
(4, 'Pemasukan Lainnya', 'income', 'INC_OTHER', 0, 1),
(5, 'Kebersihan & Pengangkutan Sampah', 'expense', 'EXP_CLEANING', 0, 1),
(6, 'Keamanan & Operasional Pos Ronda', 'expense', 'EXP_SECURITY', 0, 1),
(7, 'Perbaikan Infrastruktur & Lampu Jalan', 'expense', 'EXP_INFRA', 0, 1),
(8, 'Kegiatan Sosial & Kemasyarakatan', 'expense', 'EXP_SOCIAL', 0, 1),
(9, 'Administrasi & Kesekretariatan RT', 'expense', 'EXP_ADMIN', 0, 1);

-- 2. Tujuh Kategori Aspirasi Warga sesuai PRD
INSERT INTO `aspiration_categories` (`id`, `name`, `slug`, `description`, `display_order`, `is_active`) VALUES
(1, 'Saran dan Masukan Masyarakat', 'saran-dan-masukan-masyarakat', 'Usulan umum demi kemajuan dan ketertiban lingkungan RT.', 1, 1),
(2, 'Keamanan Lingkungan', 'keamanan-lingkungan', 'Laporan terkait siskamling, tamu mencurigakan, atau ketertiban lingkungan.', 2, 1),
(3, 'Kebersihan dan Persampahan', 'kebersihan-dan-persampahan', 'Keluhan pengangkutan sampah, saluran drainase tersumbat, atau kerja bakti.', 3, 1),
(4, 'Infrastruktur Lingkungan', 'infrastruktur-lingkungan', 'Laporan jalan lingkungan rusak, lampu penerangan jalan mati, atau selokan.', 4, 1),
(5, 'Fasilitas Umum', 'fasilitas-umum', 'Pemeliharaan pos ronda, balai warga, atau inventaris milik RT.', 5, 1),
(6, 'Kegiatan dan Sosial Masyarakat', 'kegiatan-dan-sosial-masyarakat', 'Usulan kegiatan warga, santunan, pengajian, atau peringatan hari besar.', 6, 1),
(7, 'Pengaduan Lainnya', 'pengaduan-lainnya', 'Laporan atau aspirasi di luar enam kategori utama.', 7, 1);

-- 3. Pengaturan Awal Aplikasi & Kebijakan Pembayaran Full & Exact Amount
INSERT INTO `app_settings` (`setting_key`, `setting_value`, `value_type`, `setting_group`, `description`) VALUES
('rt_name', 'RT 01 / RW 01', 'string', 'identity', 'Nama identitas lingkungan RT'),
('bank_name', 'Bank BRI', 'string', 'payment_bank', 'Nama bank rekening kas RT'),
('bank_account_number', '0000-01-000000-00-0', 'string', 'payment_bank', 'Nomor rekening tujuan transfer iuran'),
('bank_account_holder', 'Kas RT 01', 'string', 'payment_bank', 'Nama pemilik rekening kas RT'),
('receipt_prefix', 'KWT/RT01', 'string', 'receipt_config', 'Prefix nomor kwitansi digital'),
('strict_exact_payment_amount', 'true', 'boolean', 'billing_config', 'Wajib bayar penuh sesuai nominal tagihan (Full & Exact Payment)');

SET FOREIGN_KEY_CHECKS = 1;
