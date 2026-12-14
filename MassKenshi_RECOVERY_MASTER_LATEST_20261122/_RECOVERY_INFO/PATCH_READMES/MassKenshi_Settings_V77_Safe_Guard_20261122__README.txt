MassKenshi Settings V77 - Safe Guard

ISI PATCH:
- pengaturan_eligibility.php
- proses_pengaturan_eligibility.php
- pengaturan_pertandingan.php
- install_pengaturan_pertandingan_v77.php

PERUBAHAN UTAMA:
1. Eligibility tetap Admin-only + POST + CSRF; error DB tidak ditampilkan mentah.
2. Penyimpanan Eligibility memakai transaction. Jika rule benar-benar berubah, Finalisasi kontingen dikembalikan DRAFT.
3. Pengaturan Pertandingan tidak lagi CREATE/ALTER tabel saat halaman dibuka.
4. Jika struktur lama belum siap, halaman menampilkan link Installer V77. Installer hanya dijalankan sekali oleh Admin.
5. Penyimpanan Pengaturan Pertandingan memakai transaction untuk DML konfigurasi.
6. Finalisasi kontingen hanya dibatalkan bila bagian aturan pendaftaran berubah. Mengubah timer/pool/denda tidak membatalkan Finalisasi.
7. Sinkronisasi legacy juara_3_bersama hanya untuk kelas yang belum mempunyai drawing_rule_snapshot.
8. Bug reset_default V70 diperbaiki: konfigurasi V70 default ikut disiapkan saat reset.
9. Detail exception hanya masuk error_log server.

TABEL YANG DAPAT DITULIS OLEH PATCH:
- config_eligibility_kejuaraan
- kelas_eligibility_rule
- pendaftaran_rule_finalisasi (hanya status Finalisasi)
- config_aturan_pertandingan_aktif
- pengaturan_sistem
- konfigurasi V70 melalui helper v70SaveConfig yang sudah ada
- master_kelas.juara_3_bersama HANYA kelas tanpa snapshot drawing

INSTALLER V77 (hanya bila warning struktur muncul):
- membuat config_aturan_pertandingan_aktif
- membuat drawing_rule_snapshot
- membuat pendaftaran_rule_finalisasi bila belum ada
- menambah juara_3_override, status_medali, durasi_override_detik bila belum ada
- seed konfigurasi default bila kosong

TIDAK MENYENTUH:
- nilai juri / hasil_embu / penilaian_disahkan
- pemenang pertandingan
- hasil_drawing yang sudah ada
- jadwal/rundown
- medali/klasemen
- pengesahan pertandingan
