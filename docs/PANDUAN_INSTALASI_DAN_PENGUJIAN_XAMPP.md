# Panduan Instalasi, Integrasi & Pengujian Lengkap (XAMPP & VS Code)
**Proyek:** Sistem Informasi Layanan Aspirasi Masyarakat dan Transparansi Pengelolaan Kas RT/RW Berbasis Web (SILATKAS-RT)

---

## 1. Persiapan Database MySQL di XAMPP
1. Buka **XAMPP Control Panel**, lalu klik **Start** pada **Apache** dan **MySQL**.
2. Buka `http://localhost/phpmyadmin` dan pastikan database `silatkas_rt` telah dibuat (atau *import* file `database/schema/silatkas_rt_master_mysql_setup.sql`).

---

## 2. Konfigurasi & Menjalankan Backend Laravel (`backend/`)
1. Buka terminal di VS Code dan masuk ke direktori `backend`:
   ```bash
   cd backend
   ```
2. Pastikan file `.env` memiliki konfigurasi database berikut:
   ```env
   APP_NAME="SILATKAS-RT"
   APP_URL=http://127.0.0.1:8000

   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=silatkas_rt
   DB_USERNAME=root
   DB_PASSWORD=

   INITIAL_KETUA_RT_EMAIL=ketua.rt@silatkas.local
   INITIAL_BENDAHARA_EMAIL=bendahara.rt@silatkas.local
   INITIAL_ADMIN_PASSWORD=ChangeMeImmediately!2026
   ```
3. Daftarkan alias Middleware pada `backend/bootstrap/app.php`:
   ```php
   ->withMiddleware(function (Middleware $middleware) {
       $middleware->alias([
           'active.account' => \App\Http\Middleware\EnsureAccountIsActive::class,
           'role' => \App\Http\Middleware\RoleMiddleware::class,
       ]);
   })
   ```
4. Pilih satu cara inisialisasi database:

   - Untuk database baru yang masih kosong dan akan dikelola oleh migrasi Laravel, jalankan:
   ```bash
   php artisan key:generate
   php artisan migrate --seed
   ```
   - Untuk database yang sudah berisi data, buat backup terlebih dahulu lalu jalankan `php artisan migrate --force` untuk menerapkan migrasi yang belum dijalankan.
   - Jangan jalankan `php artisan migrate:fresh` pada database berisi data karena perintah tersebut menghapus semua tabel lalu membuat ulang skema. Jangan mencampur impor skema SQL lengkap dengan migrasi Laravel pada database yang sama.

   Seeder awal membuat akun Ketua RT & Bendahara beserta kategori aspirasi dan kategori buku kas.
5. Jalankan server API Laravel:
   ```bash
   php artisan serve --host=127.0.0.1 --port=8000
   ```

---

## 3. Menjalankan Frontend (`frontend/`)
1. Di VS Code, Anda dapat menjalankan folder `frontend/` menggunakan ekstensi **Live Server** (biasanya berjalan di `http://127.0.0.1:5500/frontend/index.html`) atau meletakkan proyek di dalam `C:\xampp\htdocs\project-silatkas-rt\frontend`.
2. File `frontend/assets/js/config/api.js` sudah otomatis terhubung ke `http://127.0.0.1:8000/api`.

---

## 4. Skenario Pengujian End-to-End (Black-Box & UAT Sesuai Proposal)
1. **Login sebagai Admin (Ketua RT):**
   * Buka `login.html`, masuk menggunakan email `ketua.rt@silatkas.local` dan password sesuai `.env` (`ChangeMeImmediately!2026`).
   * Buka menu **Kode Undangan RT** $ightarrow$ buat kode undangan baru (misal: `RT01-WARGA-2026`).
   * Buka menu **Jenis Iuran & Tagihan** $ightarrow$ tambahkan jenis iuran *"Iuran Kas & Kebersihan Bulanan"* sebesar `Rp 50.000`.
2. **Registrasi Akun Warga Baru:**
   * Buka `register.html`, masukkan kode `RT01-WARGA-2026`, klik **Cek Kode**, lalu isi data Rumah `A-01`, 16 digit Nomor KK & NIK, serta email/password warga.
   * Coba login sebelum disetujui $ightarrow$ sistem akan menolak akses karena status masih `pending`.
3. **Persetujuan Warga oleh Admin & Tagihan Otomatis:**
   * Login kembali sebagai Admin $ightarrow$ buka **Manajemen Warga** $ightarrow$ klik **Detail NIK/KK** untuk memeriksa identitas terdekripsi $ightarrow$ klik **Setujui**.
   * Sistem otomatis mengaktifkan akun warga Rumah `A-01` dan menerbitkan tagihan bulan berjalan.
4. **Pembayaran Iuran Warga (Full & Exact Amount) & Kwitansi PDF:**
   * Login sebagai Warga Rumah `A-01` $ightarrow$ buka **Bayar Iuran & Kwitansi** $ightarrow$ unggah foto bukti transfer sebesar `Rp 50.000`.
   * Login sebagai Admin $ightarrow$ buka **Verifikasi Pembayaran** $ightarrow$ periksa bukti transfer $ightarrow$ klik **Setujui & Terbitkan Kwitansi**.
   * Periksa **Dashboard Admin** & **Buku Kas RT**: Saldo kas otomatis bertambah `Rp 50.000` (dengan `source_type = dues_payment`) dan tidak bisa diinput ganda.
   * Warga kini dapat mengklik tombol **Unduh Kwitansi PDF** pada halaman tagihannya.
5. **Pencatatan Pengeluaran Kas RT (Wajib Foto Nota):**
   * Pada menu **Buku Kas RT** (Admin), catat pengeluaran *"Beli Lampu Jalan Gang Melati"* sebesar `Rp 15.000` beserta unggahan foto nota.
   * Warga dapat melihat pengeluaran tersebut beserta foto notanya secara transparan di menu **Transparansi Kas RT**.
6. **Layanan Aspirasi & Pengaduan Warga:**
   * Warga membuka menu **Layanan Aspirasi Warga** $ightarrow$ memilih salah satu dari 7 kategori $ightarrow$ mengirim laporan beserta foto pendukung.
   * Admin membuka menu **Manajemen Aspirasi** $ightarrow$ mengubah status menjadi `Diproses` / `Selesai` beserta tanggapan resmi yang langsung terlihat oleh warga.
