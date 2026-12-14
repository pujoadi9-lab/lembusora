# MassKenshi V5 - PHP/API Patch

Patch ini ditujukan untuk aplikasi `masskenshi` dan database `kavf9497_masskenshi`.

## Isi
- `masskenshi/api_v4.php` — replacement API V4 dengan validasi, transaksi, timer server-side, court locking, result idempotency guard, dan logging.
- `masskenshi/api_submit_nilai.php` — perbaikan pemetaan `peserta_id` (mendukung ID atlet dari session_matras dan ID hasil_drawing lama), validasi session, serta penyimpanan score dengan kunci atlet.
- `masskenshi/api_trigger.php` — tidak lagi menyimpan Pusher secret di source; memakai environment variable.
- `masskenshi/dashboard_wasit.php` — submit nilai sekarang memeriksa HTTP/status JSON sebelum menampilkan "Berhasil".
- `upgrade_v5_patch.sql` — menambahkan kolom/tabel yang dibutuhkan API dan membangun ulang `v_live_court`.

## Urutan instalasi
1. Backup database.
2. Jalankan `upgrade_v5_patch.sql` melalui phpMyAdmin.
3. Salin tiga PHP replacement dan `dashboard_wasit.php` ke folder aplikasi.
4. Pastikan `vendor/` tetap ada.
5. Untuk Pusher, set environment:
   - `PUSHER_APP_ID`
   - `PUSHER_APP_KEY`
   - `PUSHER_APP_SECRET`
   - `PUSHER_CLUSTER=ap1`
6. Uji:
   - login admin
   - generate satu kelas Randori
   - assign court
   - panggil
   - start/pause/reset timer
   - input score
   - simpan hasil
   - buka bracket dan TV

## Catatan penting
Patch V5 ini memperbaiki kontrak PHP/API dan konsistensi database V4. Generator bracket yang ada masih merupakan **single-elimination dengan perebutan juara 3**, bukan Double Elimination penuh. Implementasi Winner Bracket + Losers Bracket + Grand Final sebaiknya dibuat sebagai tahap engine berikutnya, agar tidak merusak data pertandingan yang sudah berjalan.

## Keamanan
File `config.php` pada paket lama berisi kredensial database. Setelah deployment, pindahkan kredensial ke environment/config di luar web root dan ganti password database jika kredensial tersebut pernah dipublikasikan.
