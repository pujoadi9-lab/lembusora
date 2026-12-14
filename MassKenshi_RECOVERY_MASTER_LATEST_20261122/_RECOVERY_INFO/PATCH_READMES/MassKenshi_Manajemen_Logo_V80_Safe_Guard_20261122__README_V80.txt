MASS KENSHI - MANAJEMEN LOGO V80 SAFE GUARD
Tanggal: 22 November 2026

ISI PATCH
1. manajemen_logo.php
2. proses_manajemen_logo.php

CARA PASANG
1. Backup file lama:
   - manajemen_logo.php
   - proses_manajemen_logo.php
2. Copy dua file V80 ke folder utama MassKenshi dan overwrite file lama.
3. Tidak perlu import SQL.
4. Login Admin, lalu uji:
   - upload Logo Kejuaraan
   - upload Logo Penyelenggara
   - upload/hapus Logo Laporan Akhir
   - ubah Nama Kejuaraan
   - upload video standby kecil terlebih dahulu
   - ganti mode Logo/Video

HARDENING V80
- proses_manajemen_logo.php POST-only.
- CSRF menggunakan hash_equals().
- Logo wajib is_uploaded_file + getimagesize + MIME + kesesuaian ekstensi.
- Folder dibuat 0775, bukan 0777.
- Nama file logo/video menggunakan random_bytes().
- Safe-delete membatasi penghapusan hanya ke file yang dibuat modul.
- Database diubah lebih dulu; file lama baru dihapus setelah DB sukses.
- Perubahan penting dibungkus transaction.
- Video MP4/WebM wajib lolos signature file (MP4=ftyp, WebM=EBML).
- application/octet-stream hanya diterima bila signature video valid.
- Chunk upload memeriksa konsistensi metadata antar chunk.
- Error internal dicatat di error_log; detail DB/server tidak ditampilkan ke pengguna.

WRITE DATABASE
Patch ini hanya menulis:
- pengaturan_logo
- pengaturan_sistem

WRITE FILESYSTEM
- assets/img/
- uploads/standby/
- uploads/standby/.chunks/ (sementara saat chunk upload)

TIDAK MENULIS LANGSUNG KE
- master_kelas
- atlet
- hasil_drawing
- hasil_embu
- pertandingan
- rundown_detail
- jadwal_pertandingan
- penilaian
- perolehan_medali
- klasemen_juara
- pengesahan

CATATAN
Fitur Backup/Restore tetap menunjuk proses_backup_restore.php. File backend Backup/Restore tidak termasuk patch V80 dan harus diaudit terpisah sebelum diberi status aman penuh.
