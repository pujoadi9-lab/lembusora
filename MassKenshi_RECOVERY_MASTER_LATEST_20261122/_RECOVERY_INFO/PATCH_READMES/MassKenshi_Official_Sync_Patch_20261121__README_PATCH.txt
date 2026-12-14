MASSKENSHI - PATCH SINKRONISASI MANAGER OFFICIAL
Tanggal: 21 November 2026

FILE SIAP COPY-PASTE:
1. pengaturan_urutanmain_official.php
2. urutanmain_official.php
3. api_urutanmain_official.php

TUJUAN PATCH:
- Satu sumber hari resmi: pengaturan_sistem.setting_key = official_generated_day.
- Halaman pengaturan tidak lagi dapat mengubah Hari Aktif/Preview secara manual.
- API dan halaman Official selalu membaca hari resmi yang sama.
- Status BERTANDING hanya muncul jika panitera_assignment_state.status = 'active'.
- Partai queued tidak otomatis dianggap BERTANDING.
- BERIKUTNYA hanya diambil sesudah partai active.
- Deteksi BYE API disamakan dengan halaman Official, termasuk label BYE pada kolom kontingen.
- Cache API tetap 4 detik dan dibedakan per Court + Hari resmi.
- Output JSON di halaman diperkeras dengan JSON_HEX_*.

YANG TIDAK DIUBAH:
- rundown_detail
- hasil pertandingan / nilai juri
- hasil_drawing
- pemenang
- drawing/bagan
- pengesahan
- medali
- logika G-15 existing (termasuk fallback legacy hasil_drawing) tidak dirombak.

PEMASANGAN:
- Backup 3 file lama.
- Copy ketiga file patch ke folder aplikasi dan timpa file dengan nama yang sama.
- Tidak perlu import SQL.
- Tidak perlu perubahan struktur database.

PENGUJIAN MINIMAL:
1. Buka pengaturan_urutanmain_official.php sebagai admin.
2. Pastikan Hari Resmi sesuai hari terakhir yang berhasil di-Generate.
3. Simpan Sembunyikan Selesai / Maksimum Antrian.
4. Buka urutanmain_official.php?court=1.
5. Saat belum ada status active, tidak boleh ada label BERTANDING palsu.
6. Saat Panitera mengaktifkan satu partai, hanya partai itu yang menjadi BERTANDING.
7. Setelah status done, partai berubah menjadi SELESAI pada polling berikutnya.
