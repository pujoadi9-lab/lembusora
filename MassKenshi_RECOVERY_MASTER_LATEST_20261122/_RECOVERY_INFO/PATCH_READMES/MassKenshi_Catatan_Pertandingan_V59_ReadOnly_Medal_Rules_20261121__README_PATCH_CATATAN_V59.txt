MASSKENSHI V59 - CATATAN PERTANDINGAN READ-ONLY + ATURAN PRESTASI/EKSIBISI/FESTIVAL
Tanggal: 21 November 2026

FILE DALAM PATCH
1. catatan_pertandingan.php
2. download_juara_mc.php

TUJUAN PATCH
- Membuka/refresh halaman Catatan Pertandingan tidak lagi otomatis menyinkron/menulis perolehan_medali.
- Download Laporan Akhir (.DOC) bersifat read-only terhadap medali/hasil pertandingan.
- Download Daftar Juara MC bersifat read-only dan memakai sumber data yang sama dengan Catatan Pertandingan.
- Penulisan/sinkronisasi perolehan_medali hanya terkait aksi eksplisit Admin: Refresh / Trace Pemenang.
- PRESTASI masuk Klasemen Juara Umum.
- EKSIBISI tidak masuk Klasemen Juara Umum tetapi tetap tampil pada Daftar Juara Per Kelas / MC.
- FESTIVAL tidak masuk Klasemen Juara Umum tetapi tetap tampil pada Daftar Juara Per Kelas / MC; Festival ditampilkan per pool (Juara 1, Juara 2, Juara 3 Bersama) bila hasil resmi seluruh peserta pool sudah tersedia.
- Klasemen Juara Umum menghitung ulang secara read-only dan memfilter kelas non-Prestasi, sehingga record medali lama/stale Eksibisi/Festival tidak ikut terhitung.

TIDAK DIUBAH
- skor Randori
- nilai Embu
- hasil_embu
- hasil_drawing
- rundown_detail
- bagan pertandingan
- pemenang pertandingan
- status Panitera
- pengesahan

CARA PASANG
1. Backup file lama:
   - catatan_pertandingan.php
   - download_juara_mc.php
2. Copy dua file patch ke folder aplikasi MassKenshi dan timpa file lama.
3. Tidak perlu import SQL.
4. Login Admin lalu buka Catatan & Rekap Pertandingan.

UJI WAJIB
A. Buka halaman Catatan Pertandingan lalu refresh browser beberapa kali.
   - Tidak boleh mengubah skor/hasil/bagan.
   - Tidak boleh menjalankan sinkronisasi medali otomatis.
B. Kelas PRESTASI yang sudah memiliki podium resmi harus masuk Klasemen Juara Umum dan MC.
C. Kelas EKSIBISI harus tetap tampil pada MC tetapi medalinya tidak menambah klasemen Juara Umum.
D. Kelas FESTIVAL harus tetap tampil pada MC per pool tetapi tidak menambah klasemen Juara Umum.
E. Klik Download Laporan Akhir dan Download Daftar Juara MC.
   - Hasil download harus konsisten dengan halaman.
   - Download tidak boleh menjadi pemicu sinkronisasi medali.
F. Klik Refresh / Trace Pemenang hanya ketika memang ingin melakukan sinkronisasi data turunan juara/medali dari hasil resmi.

CATATAN FAIL-SAFE FESTIVAL
Patch tidak menebak juara Festival. Jika pool tidak dapat dipetakan dengan pasti atau belum semua peserta memiliki hasil Embu resmi, daftar juara Festival belum ditampilkan sebagai lengkap sampai sumber resmi tersedia.
