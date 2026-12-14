MASSKENSHI FESTIVAL TANDOKU V79 - SAFE GUARD
Tanggal: 22 November 2026

ISI PATCH
1. festival_tandoku.php
2. proses_festival_tandoku.php

CARA PASANG
1. Backup file lama:
   - festival_tandoku.php
   - proses_festival_tandoku.php
2. Copy dua file V79 ke folder utama aplikasi MassKenshi.
3. Tidak ada SQL baru yang harus di-import jika tabel Festival sudah tersedia.
4. Login sebagai Admin dan buka kelas yang sudah dikonfigurasi sebagai:
   - jenis_lomba = EMBU
   - status_kelas = FESTIVAL
   - jenis_pertandingan_detail = EMBU_TANDOKU
   - format_pertandingan = FESTIVAL_POOL

PERBAIKAN V79
- Endpoint proses wajib POST.
- Admin session + CSRF hash_equals().
- Peserta diprioritaskan berdasarkan pemetaan_by_name.kelas_id.
- Fallback nama kategori hanya untuk data legacy dengan kelas_id NULL/0.
- Menolak Festival bila sudah ada jejak drawing/pertandingan legacy.
- Shuffle Fisher-Yates menggunakan random_int().
- Transaction + SELECT ... FOR UPDATE pada state Festival.
- Audit setiap putaran disimpan sebagai JSON + SHA-256.
- SHA-256 dihitung ulang dan dibandingkan saat drawing berikutnya dan Finalisasi.
- Metadata kelas_id/run_id/round_no pada audit diverifikasi.
- Final pool divalidasi: tidak boleh ada atlet, slot, atau nomor undian ganda.
- Halaman FINAL mencocokkan festival_pool_peserta dengan audit final.
- Reset ditolak jika kelas sudah masuk hasil drawing, bagan, rundown, jadwal, scoring/hasil Embu, medali, atau klasemen.
- Error PDO/database tidak dibocorkan ke browser; detail masuk error_log.

TABEL YANG DITULIS OLEH V79
- festival_drawing_state
- festival_drawing_audit
- festival_pool_peserta

TABEL YANG TIDAK DITULIS
- master_kelas
- hasil_drawing
- pertandingan
- rundown_detail
- jadwal_pertandingan
- hasil_embu
- penilaian_embu_disahkan
- perolehan_medali
- klasemen_juara
- pengesahan pertandingan
- data atlet/kontingen

CATATAN PENTING LINTAS MODUL
V79 mencegah Drawing Festival dimulai/finalisasi jika kelas sudah memiliki jejak engine drawing/pertandingan lama.
Namun file drawing_bagan.php bukan bagian dari patch ini. Karena itu, untuk proteksi dua arah 100%, engine Drawing Utama juga sebaiknya diberi guard agar menolak kelas dengan festival_drawing_state ACTIVE / FINAL_PENDING / FINAL.
V79 sengaja TIDAK mengubah master_kelas.status_drawing menjadi "Sudah Diundi", karena status tersebut pada engine lama biasanya mengasumsikan adanya hasil_drawing dan dapat menimbulkan inkonsistensi.

OPERASIONAL
- Drawing: jalankan 1 atau 3 putaran sesuai konfigurasi.
- Setelah putaran terakhir: klik Kunci Hasil Final.
- Reset Run hanya dipakai sebelum kelas masuk ke tahap jadwal/scoring/hasil downstream.
- Audit lama dan pool final run lama tidak dihapus saat reset; disimpan sebagai histori.
