# Kisah Kekal CRM (Laravel + React)

CRM Kanban booking photobooth dengan antarmuka React yang sama seperti proyek asal, API Laravel, dan database MySQL.

## Menjalankan lokal

1. Pastikan PHP 8.3+, Composer, Node.js, npm, dan MySQL tersedia.
2. Buat database MySQL bernama `crm_kanban` (atau ubah `DB_DATABASE`).
3. Atur `.env` dari `.env.example` (salin jika belum ada), lalu isi kredensial database MySQL.
4. Jalankan:

   ```sh
   composer install
   php artisan key:generate
   php artisan migrate
   npm install
   npm run build
   ```

5. Buat akun superadmin pertama:

   ```sh
   php artisan db:seed --class=SuperAdminSeeder
   ```

   Kredensial dapat diatur melalui `SUPERADMIN_NAME`, `SUPERADMIN_EMAIL`, dan `SUPERADMIN_PASSWORD` di `.env`. Untuk produksi, gunakan password yang kuat dan jangan membiarkan nilai fallback default.

6. Jalankan `php artisan serve` lalu buka URL yang ditampilkan. Saat mengembangkan React, jalankan `npm run dev` di terminal lain.

API mempertahankan endpoint dan format JSON proyek asal, sehingga komponen React dapat dipakai tanpa perubahan alur. Login memakai cookie sesi HttpOnly, SameSite Strict selama 12 jam; request mutasi selain booking publik memerlukan header `X-Requested-With: crm`.

## Fitur backend

- Login/logout, manajemen akun admin/superadmin, penguncian setelah 5 login gagal, dan audit.
- Board, list, kartu, label, aktivitas kartu, arsip 30 hari, serta operasi pindah dengan transaksi.
- Endpoint booking eksternal dan notifikasi SSE. Atur `BOOKING_KEY` minimal 24 karakter. `BOOKING_LIST_ID` opsional; jika kosong, booking masuk ke list aktif pertama.
- `CORS_ORIGIN` opsional untuk membatasi origin browser pada endpoint booking; kosong mengizinkan semua origin untuk endpoint publik tersebut.
- Pada mode `APP_ENV=local`, SSE ditutup singkat dan tersambung ulang tiap 5 detik agar `php artisan serve` di Windows tidak tertahan oleh koneksi panjang. Mode produksi memakai koneksi SSE persisten.

Database baru dibuat melalui migration Laravel: `php artisan migrate`. SQL asal proyek tersimpan sebagai referensi di `database/legacy-source/`; tidak memuat data transaksi/akun. Jika ingin memindahkan data database lama, ekspor tabel dari MySQL lama lalu impor/transformasikan sebelum digunakan.
