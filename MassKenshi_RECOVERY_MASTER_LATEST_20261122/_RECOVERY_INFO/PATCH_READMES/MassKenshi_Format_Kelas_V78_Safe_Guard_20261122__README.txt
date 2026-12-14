MASSKENSHI FORMAT KELAS V78 - SAFE GUARD
=========================================

ISI PATCH
1. pengaturan_format_kelas.php
2. proses_pengaturan_format_kelas.php

CARA PASANG
- Backup dua file lama.
- Copy dua file V78 ke folder utama MassKenshi dan timpa file lama.
- Tidak perlu import SQL baru jika tabel kelas_format_config sudah tersedia.

PERBAIKAN V78
- Backend wajib POST.
- Admin-only + CSRF hash_equals dipertahankan.
- Format kelas dikunci jika kelas sudah memiliki salah satu:
  * status drawing Sudah Diundi
  * aturan_snapshot_locked
  * drawing_rule_snapshot / kelas_rule_snapshot
  * hasil_drawing / pertandingan
  * jadwal_pertandingan / rundown_detail
  * hasil_embu / penilaian_embu_disahkan / log_skor_bagan
  * perolehan_medali / klasemen_juara
  * festival_pool_peserta
- Pesan error internal dicatat ke error_log server, bukan ditampilkan mentah.
- CSRF diregenerasi setelah simpan berhasil.
- Informasi UI dikoreksi: kelas_format_config dapat memengaruhi resolver medali/Juara Umum.

WRITE DATABASE
- UPDATE kelas_format_config (aksi legacy)
- INSERT ... ON DUPLICATE KEY UPDATE kelas_format_config (aksi save)

TIDAK MENULIS KE
master_kelas, hasil_drawing, pertandingan, jadwal_pertandingan,
rundown_detail, hasil_embu, penilaian, perolehan_medali,
klasemen_juara, pengesahan, atlet, atau kontingen.

CATATAN
- V78 sengaja konservatif. Bila kelas sudah masuk jadwal/rundown atau memiliki
  histori pertandingan, format tidak dapat diubah dari halaman ini.
- Bila benar-benar perlu mengulang kelas, lakukan prosedur reset resmi terlebih dahulu.
