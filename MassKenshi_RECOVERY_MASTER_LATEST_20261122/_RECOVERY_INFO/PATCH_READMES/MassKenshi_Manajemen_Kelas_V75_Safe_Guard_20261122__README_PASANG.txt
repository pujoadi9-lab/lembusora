MASSKENSHI V75 - MANAJEMEN KELAS SAFE GUARD
Tanggal: 22 November 2026

ISI PATCH
1. manajemen_kelas.php
2. proses_manajemen_kelas.php

CARA PASANG
1. Backup file lama:
   - manajemen_kelas.php
   - proses_manajemen_kelas.php
2. Copy dua file dari ZIP ini ke folder aplikasi MassKenshi dan timpa file lama.
3. Tidak perlu import SQL untuk instalasi MassKenshi yang saat ini sudah menjalankan V58/V67 ini.
4. Buka Manajemen Kelas dan uji tambah satu kelas baru yang belum dipakai.

PENGAMAN V75
- Semua mutasi backend wajib Admin + POST + CSRF.
- Hapus kelas tidak lagi memakai GET/token di URL.
- Hapus kelas otomatis DITOLAK jika kelas sudah punya pendaftaran, drawing, jadwal, rundown, nilai, hasil, medali, audit/snapshot, pool Festival, atau histori pertandingan terkait.
- Hapus Semua Kelas hanya berjalan bila SELURUH kelas benar-benar belum digunakan.
- Edit kelas otomatis DITOLAK bila kelas sudah digunakan/drawing/historis.
- Tidak ada CREATE TABLE / ALTER TABLE saat halaman dibuka atau backend dipanggil.
- Nama kelas duplikat dicegah pada tambah satuan, tambah masal, dan edit.
- Kolom SISTEM pada Tambah Masal sekarang benar-benar diterapkan:
    kosong / FOLLOW / DEFAULT = mengikuti aturan aktif
    nama sistem valid          = OVERRIDE khusus kelas
- Nilai konfigurasi sistem yang ditanam ke JavaScript memakai json_encode(), bukan addslashes().
- Error database tidak ditampilkan mentah ke browser; detail dicatat ke error log server.

DATA YANG TIDAK DISENTUH OLEH PATCH SAAT HALAMAN HANYA DIBUKA
- hasil pertandingan
- nilai juri
- pengesahan
- drawing/bagan
- medali
- jadwal
- atlet/kontingen

CATATAN PENTING
Backend proses_import_kelas.php tidak termasuk dalam dua file yang diberikan untuk audit ini, sehingga keamanan Import CSV kelas belum diubah oleh patch V75 ini.

Jika backend menampilkan pesan struktur master_kelas belum lengkap, jangan lanjutkan perubahan kelas. Database perlu disamakan dengan schema MassKenshi yang sekarang terlebih dahulu; V75 sengaja tidak mengubah schema otomatis saat operasional.
