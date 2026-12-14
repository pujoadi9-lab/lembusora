MASSKENSHI PENIMBANGAN RANDORI V84 - OFFICIAL / TEST SAFE GUARD
Tanggal: 22 November 2026

ISI PATCH
1. penimbangan_randori.php
2. proses_penimbangan.php
3. proses_loloskan_semua_randori.php

CARA PASANG
1. Backup ketiga file lama bila sudah ada di server.
2. Upload/overwrite tiga file di folder aplikasi MassKenshi.
3. Tidak perlu import SQL dan tidak ada perubahan struktur database.
4. Login Admin lalu buka menu Penimbangan Randori.

PERUBAHAN UTAMA
- kelas_id/master_kelas menjadi otoritas utama penentuan Randori.
- Nama kategori hanya fallback untuk data legacy kelas_id=0.
- Referensi kelas_id yang rusak tidak diam-diam dianggap Randori.
- Deduplikasi peserta menggunakan kelas_id + atlet_id.
- Status otomatis dihitung ulang di server; hidden range dari browser tidak dipercaya.
- POST-only + Admin strict + CSRF hash_equals pada backend Admin.
- Error database dicatat ke error_log dan tidak dibocorkan ke layar.
- Kelas yang sudah memiliki Drawing/Jadwal/Pertandingan dikunci dari perubahan timbang.
- Naik Kelas/Turun Kelas tetap dipertahankan.
- Saat pindah kelas, pendaftaran_atlet dan pemetaan_by_name disinkronkan dalam transaksi.
- Tombol LOLOSKAN SEMUA RANDORI tetap ada KHUSUS MODE UJI COBA.
- Mass-pass hanya mengubah atlet.status_timbang menjadi Lulus; tidak mengubah berat, kelas, Embu, drawing, jadwal, nilai, atau hasil.
- Mass-pass dikunci bila sudah ada data Drawing/Jadwal/Pertandingan Randori.
- Konfirmasi wajib: LOLOSKAN SEMUA RANDORI.

CATATAN
- Patch ini untuk halaman ADMIN Penimbangan Randori.
- Portal Petugas Penimbangan memakai penimbangan_petugas.php + proses_penimbangan_petugas.php yang terpisah dan tidak diubah oleh V84 ini.
