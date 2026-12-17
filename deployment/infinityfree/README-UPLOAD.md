# WCMS - Upload manual ke InfinityFree

Paket ini disiapkan untuk upload melalui File Manager. Folder yang diunggah adalah isi dari `htdocs`, bukan folder `htdocs`-nya sebagai folder bertingkat.

## 1. Siapkan hosting

1. Buat database MySQL dari panel InfinityFree dan catat nama database, username, host, serta password yang diberikan panel.
2. Pastikan domain sudah menggunakan HTTPS/SSL.
3. Buka File Manager pada folder web root domain, biasanya bernama `htdocs`.

## 2. Upload aplikasi

1. Upload seluruh isi `deployment/infinityfree/htdocs/` ke `htdocs` di hosting.
2. Pastikan file tersembunyi `.htaccess` dan `.env.production.example` ikut ter-upload.
3. Rename `.env.production.example` menjadi `.env`.
4. Edit `.env`:
   - `APP_URL` menjadi URL domain yang sebenarnya.
   - `DB_DATABASE` menjadi nama database dari panel.
   - Verifikasi `DB_HOST`, `DB_USERNAME`, dan `DB_PASSWORD` sesuai panel.
   - Pertahankan `APP_KEY` yang sudah disediakan. Jangan menjalankan `key:generate`.
   - Pertahankan `APP_DEBUG=false`.

## 3. Import database

1. Buka phpMyAdmin database hosting.
2. Import file `deployment/infinityfree/wcms.sql`.
3. Jangan menjalankan `migrate:fresh`, seeder, atau perintah yang menghapus tabel setelah import.
4. Pastikan tabel `users` dan data akun role VM, CS, dan 3PL tetap ada. Jangan mengubah username/password.

## 4. Folder upload

Pastikan folder berikut ada dan dapat ditulis oleh aplikasi:

```text
storage/app/public
storage/framework/cache
storage/framework/sessions
storage/framework/views
storage/logs
```

`.htaccess` root memetakan URL `/storage/...` ke `storage/app/public/...` dan memblokir akses langsung ke source Laravel.

## 5. Verifikasi setelah upload

1. Buka halaman login melalui HTTPS.
2. Login dengan akun VM, CS, dan 3PL yang sudah ada di database.
3. Uji complaint, upload bukti, Monitoring Complaint, Daftar Keluhan, dan Riwayat Keluhan.
4. Pastikan tiket 3PL otomatis mengenali vendor dan masuk ke tabel 3PL.
5. Pastikan update VM/CS tersimpan dan tiket selesai berpindah ke Riwayat Keluhan.
6. Jika muncul error, lihat error log InfinityFree. Jangan mengaktifkan `APP_DEBUG` pada website publik.

## Catatan kompatibilitas

Project membutuhkan PHP 8.2 atau lebih baru dan ekstensi yang dibutuhkan Composer, termasuk GD untuk PhpSpreadsheet. Verifikasi versi PHP dan ekstensi tersebut pada panel hosting sebelum upload.

Build frontend dan dependency production sudah disiapkan di paket ini. Tidak perlu menjalankan npm di hosting. Paket sengaja tidak membawa `.env` aktif, sehingga kredensial lokal tidak ikut ter-upload.
