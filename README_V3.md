# SISTEM PERTANDINGAN KEMPO V3

Versi ini melanjutkan sistem Kempo yang sudah ada dan menambahkan Match Engine V3.

## Fitur utama
- Konsolidasi penggunaan tabel utama (`atlet`, `kontingen`, `master_kelas`, `pemetaan_by_name`, `pendaftaran_atlet`).
- Bracket Randori otomatis 2/4/8/16/... slot.
- BYE otomatis dan propagasi pemenang.
- Status pertandingan: queued, called, running, completed, bye, cancelled.
- Kontrol skor real-time.
- Pembagian pertandingan ke Court.
- Live display per Court.
- Bracket visual otomatis refresh.
- Log setiap event pertandingan.
- 4 Court default.
- Modul Embu lama tetap dipertahankan.

## Instalasi XAMPP
1. Backup folder aplikasi dan database lama.
2. Ekstrak ZIP ke `C:\xampp\htdocs\`.
3. Jalankan Apache dan MySQL.
4. Buat database `kejuaraan_kempo`.
5. Import database lama `database.sql` (atau database Anda yang sudah berjalan).
6. Jalankan `upgrade_v3.sql` melalui phpMyAdmin.
7. Pastikan `config.php` sesuai user/password MySQL.
8. Login melalui `login_admin.php`.

## Halaman V3
- `bracket_randori.php` : bagan bracket visual.
- `match_control.php` : kontrol skor dan status pertandingan.
- `realtime_match.php` : kontrol pertandingan lama/V2 yang tetap dipertahankan.
- `live_match.php?court_id=1` : layar live Court 1.
- `live_match.php?court_id=2` : layar live Court 2.
- `hasil_podium.php` : hasil dan podium.

## Alur Randori
Tahap 2 / pendaftaran kelas
-> Generate bracket
-> BYE otomatis
-> Assign Court
-> Panggil
-> Mulai
-> Update skor
-> Selesai + pilih pemenang
-> Pemenang otomatis masuk babak berikutnya.

## Catatan
Versi ini tidak menghapus modul Embu. Untuk operasional resmi, lakukan backup database sebelum generate/reset bracket. Penetapan Juara 3 belum dipaksakan karena aturan perebutan tempat ketiga dapat berbeda antar kejuaraan.
