MassKenshi V76 - Pendaftaran Kontingen Baru
Tanggal: 22 November 2026

FILE:
1. index.php
2. manajemen_pendaftaran.php
3. proses_manajemen_pendaftaran.php
4. proses_daftar_kontingen.php

CARA PASANG:
- Backup 3 file lama.
- Copy ke folder aplikasi dan overwrite:
  index.php
  manajemen_pendaftaran.php
  proses_manajemen_pendaftaran.php
- Tambahkan file baru:
  proses_daftar_kontingen.php
- Tidak perlu import SQL.

ALUR:
Panitia > Manajemen Pendaftaran > aktifkan "Pendaftaran Kontingen Baru".
Index menampilkan tombol "Daftar Kontingen Baru".
Form: Nama Kontingen, Asal Pengkab/Pengkot, Nama Penanggung Jawab, Nomor WhatsApp.
Sistem membuat PIN format KMP-XXXXXX, menyimpan status_verifikasi=pending, lalu menampilkan PIN.
Pengguna tetap login manual menggunakan PIN; tidak ada login otomatis.

TABEL YANG DITULIS:
- pengaturan_pendaftaran (oleh Admin, key kontingen_baru)
- kontingen (oleh proses_daftar_kontingen.php)

TIDAK MENULIS:
atlet, master_kelas, hasil_drawing, hasil_embu, pertandingan, penilaian, medali, pengesahan, rundown.

KEAMANAN:
POST-only, CSRF hash_equals, status buka/tutup dicek lagi di backend, honeypot,
rate limit session 5 percobaan/10 menit, prepared statement, cek duplikat nama,
cek duplikat WhatsApp, PIN acak random_int + UNIQUE pin_akses.
