MassKenshi - Juri Embu Bertingkat V81 / Input Penilaian V26.6

BASIS SOURCE
- pengaturan_pertandingan.php: V79 STEP NILAI WASIT SETTINGS
- input_penilaian.php: V26.5 PANITERA COURT LOCK

FITUR
1. Default Global 3/5 Juri tetap tersedia.
2. Per kelas Embu dapat memiliki Default Kelas 3/5.
3. Kelas yang sama dapat berbeda per stage:
   - Pool / Penyisihan
   - Semifinal
   - Final
4. Prioritas:
   Snapshot Partai -> Stage Kelas -> Default Kelas -> Default Global.
5. Snapshot dibuat otomatis ketika PANGGIL KE MATRAS.
6. Input Penilaian menampilkan tepat 3 atau 5 kartu Juri.
7. Panel Panitera hanya menampilkan Juri aktif:
   - partai 3 Juri: J1-J3
   - partai 5 Juri: J1-J5
8. save_temp_embu dan SAHKAN NILAI memvalidasi jumlah payload Juri sesuai partai.
9. Audit snapshot hanya mengunci identitas Juri yang memang aktif pada partai.
10. Scoring:
    - 3 Juri: semua K dipakai
    - 5 Juri: K tertinggi & terendah dicoret, 3 K tengah dipakai
    - T tetap untuk tie-break sesuai alur existing.

FILE
- INSTALL_JURI_EMBU_BERTINGKAT_V81.php
- aturan_juri_embu.php
- pengaturan_pertandingan.php
- input_penilaian.php

URUTAN PASANG
1. Backup file existing.
2. Upload semua file ZIP ke folder MassKenshi.
3. Login Admin.
4. Buka INSTALL_JURI_EMBU_BERTINGKAT_V81.php sekali.
5. Setelah sukses, hapus/rename installer.
6. Buka Pengaturan Pertandingan.
7. Atur Default Global / Default Kelas / Pool / Semifinal / Final.
8. Uji kelas Embu:
   a. Pool = 3 Juri
   b. Final = 5 Juri
   c. Panggil ke Matras
   d. Pastikan Input Penilaian dan Panel Panitera berubah sesuai partai.

CATATAN
- Tidak mengubah tabel existing.
- Menambah dua tabel konfigurasi/snapshot baru.
- Tidak mengubah Randori.
- Kelipatan Nilai Wasit V79 tetap dipertahankan.
- Panitera Court Lock V26.5 tetap dipertahankan.
- Global PITA Rule tetap dipertahankan.
- Layout/Cockpit existing tidak dirombak.
- Dashboard Wasit dan Cetak Form belum disertakan dalam paket CORE ini; keduanya perlu
  membaca resolver yang sama agar seluruh ekosistem 100% mengikuti per-partai.

PHP lint seluruh file: OK.
