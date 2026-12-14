# Sistem Kejuaraan Kempo — Revisi v2

Basis aplikasi: PHP 8 + MariaDB/MySQL + Tailwind CDN.

## Instalasi XAMPP
1. Ekstrak folder ke `C:\xampp\htdocs\kejuaraan-kempo`.
2. Jalankan Apache dan MySQL.
3. Buka phpMyAdmin dan buat database bernama `kejuaraan_kempo`.
4. Import `database.sql`.
5. Pastikan `config.php` sesuai akun MySQL XAMPP Anda.
6. Buka `http://localhost/kejuaraan-kempo/`.

## Perubahan v2
- Struktur `tb_atlet`, `tb_kategori`, `tb_kontingen` dinonaktifkan/dihapus sebagai legacy; aplikasi memakai tabel utama `atlet`, `kontingen`, `master_kelas`.
- Ditambahkan `courts`, `pertandingan`, dan `pertandingan_log`.
- Bracket Randori single elimination dibuat otomatis dengan ukuran power-of-two dan BYE otomatis.
- Pemenang otomatis diteruskan ke babak berikutnya.
- Kontrol panggil, mulai, hasil, court, dan status pertandingan tersedia di `realtime_match.php`.
- Dashboard live melakukan sinkronisasi polling 2 detik sehingga dapat digunakan pada beberapa perangkat dalam LAN tanpa bergantung pada Pusher.
- Data lama `hasil_drawing` tetap dipertahankan untuk kompatibilitas dengan modul lama.

## Catatan
Untuk penggunaan produksi, ganti kredensial MySQL dan jangan menyimpan password Pusher di source code. Modul real-time v2 menggunakan database polling sebagai fallback yang tidak membutuhkan secret pihak ketiga.
