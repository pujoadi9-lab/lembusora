MASS KENSHI - PATCH KEAMANAN REKAP HASIL
Tanggal: 21 November 2026

TUJUAN
- Menutup bypass akses langsung pada rekap_hasil_panitia.php.
- Panitia wajib menggunakan token akses dan binding satu perangkat sebelum dapat mengubah status administratif SUDAH/BELUM DILAPORKAN.
- Mode Official / Manager tetap dapat dibuka langsung dan tetap 100% read-only.
- Tidak mengubah skor, nilai juri, hasil Embu/Randori, rundown_detail, drawing, bagan, pemenang, pengesahan, atau medali.

FILE
1. rekap_hasil.php
2. rekap_hasil_panitia.php
3. rekap_hasil_official.php

CARA PASANG
1. Backup tiga file lama.
2. Copy tiga file patch ke folder aplikasi MassKenshi dan timpa file lama.
3. Tidak perlu import SQL.

UJI WAJIB
A. Buka rekap_hasil_panitia.php tanpa token pada browser baru/incognito.
   Hasil yang benar: AKSES DITOLAK.
B. Buka link Panitia resmi yang berisi ?akses=TOKEN.
   Hasil yang benar: akses diterima, token kemudian dibersihkan dari address bar, dan perangkat terikat.
C. Buka link Panitia dari browser/perangkat kedua.
   Hasil yang benar: ditolak karena link sudah terikat pada perangkat pertama.
D. rekap_hasil_official.php tetap dapat dibuka langsung, tetapi tidak boleh ada checkbox/aksi perubahan status.
E. Refresh Semua Hasil tidak boleh mengubah skor, status pertandingan, bagan, atau medali.

CATATAN
Status SUDAH/BELUM DILAPORKAN adalah data administratif pada tabel rekap_pelaporan_hasil, bukan hasil pertandingan.
