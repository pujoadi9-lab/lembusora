MassKenshi Manajemen Atlet V74 - Safe Reset

ISI PATCH
- manajemen_atlet.php
- proses_hapus_semua_atlet.php

PERBAIKAN
1. Menutup stored XSS pada daftar kategori/kelas di manajemen_atlet.php.
2. Reset memakai whitelist tabel eksplisit; tidak ada lagi auto-delete semua tabel yang punya FK ke atlet.id.
3. Menambahkan pembersihan tabel yang sebelumnya tertinggal, termasuk:
   - penilaian_sementara
   - audit_trail_nilai
   - randori_warning_log
   - randori_score_breakdown
   - sinyal_pelanggaran
   - log_pelanggaran
   - pertandingan, pertandingan_log, pertandingan_panggilan
   - klasemen_juara
   - tv_presensi_state
   - festival_pool_peserta / festival drawing state & audit
   - jadwal_pertandingan
4. Panel Wasit aktif W1-W5 dipertahankan. Hanya pending pergantian yang mengacu peserta lama yang dibersihkan.
5. Tetap mempertahankan master_kelas, kontingen, config, logo, user/admin dan pengaturan sistem.
6. Tetap POST-only, Admin-only, CSRF, frasa konfirmasi, transaction dan rollback.

PEMASANGAN
1. Backup file lama.
2. Copy kedua file patch ke folder aplikasi dan timpa file dengan nama yang sama.
3. Tidak ada SQL/migration yang perlu diimport.

CATATAN PENTING
Tombol HAPUS SEMUA DATA KENSHI tetap merupakan operasi destruktif yang disengaja.
Gunakan hanya ketika benar-benar ingin mengosongkan seluruh data peserta dan data pertandingan turunannya.
