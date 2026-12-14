MASSKENSHI PORTAL AKSES V81 - SAFE GUARD
Tanggal: 22 November 2026

ISI PATCH
1. portal_akses.php
2. penimbangan_access.php

CARA PASANG
1. Backup file lama:
   - portal_akses.php
   - penimbangan_access.php
2. Copy dua file V81 ke folder utama MassKenshi, overwrite file lama.
3. Login sebagai Admin dan buka portal_akses.php.
4. Pada kartu "Penimbangan Randori", tekan "BUAT LINK PENIMBANGAN".
5. Setelah berhasil, tombol Salin Link/Buka akan aktif. Bagikan hanya ke petugas yang bertugas.

PENTING SETELAH UPGRADE
- V81 TIDAK lagi memakai token Penimbangan yang ditanam di source code lama.
- Setelah dua file V81 dipasang, link Penimbangan lama tidak digunakan lagi.
- Admin harus membuat token baru satu kali melalui Portal Akses.
- Tombol ROTASI LINK membuat login baru dengan link lama ditolak.
- Rotasi token tidak otomatis memutus browser Petugas yang SUDAH mempunyai sesi aktif; logout sesi petugas bila perlu mencabut sesi berjalan.

PERUBAHAN KEAMANAN
- Session Admin diperiksa strict (=== true).
- Portal memakai Cache-Control no-store dan Referrer-Policy no-referrer.
- Base URL tidak lagi memakai HTTP_HOST mentah; prioritas MASSKENSHI_BASE_URL bila tersedia, lalu SERVER_NAME tervalidasi.
- Pola password Court tidak ditampilkan lagi.
- Gateway Rekap Panitia/Official dipertahankan sesuai versi project saat ini: direct gateway tanpa login Admin.
- Token Penimbangan disimpan di pengaturan_sistem, bukan di source portal.
- Token Penimbangan dapat dibuat/dirotasi oleh Admin dengan CSRF protection.

WRITE DATABASE
V81 hanya menulis:
- pengaturan_sistem.setting_key = penimbangan_access_token

V81 TIDAK menulis:
- master_kelas
- hasil_drawing
- hasil_embu
- pertandingan
- rundown_detail
- jadwal
- nilai/scoring
- medali/klasemen
- pengesahan
- atlet/kontingen

Tidak diperlukan import SQL baru karena menggunakan tabel pengaturan_sistem yang sudah ada.
