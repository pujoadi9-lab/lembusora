MASSKENSHI - CHECKING PESERTA V83 READINESS SAFE GUARD
Tanggal: 22 November 2026

TUJUAN
Memperketat status READY/BELUM SIAP tanpa mengubah data peserta, drawing, scoring, hasil, medali, jadwal, atau struktur database.

PERUBAHAN UTAMA
1. Identitas WAJIB cukup salah satu: KTP / KIA / Akta / KK.
   - Checker membaca beberapa kolom legacy/baru yang tersedia, termasuk berkas_ktp dan file_identitas.
   - KK TIDAK dianggap persyaratan tambahan terpisah.
2. Mapping kelas memakai pemetaan_by_name.kelas_id sebagai sumber utama.
   - Nama kategori hanya fallback untuk data legacy kelas_id kosong/0.
3. Embu memeriksa jumlah anggota aktual terhadap master_kelas.jumlah_atlet.
   - Kurang anggota => PERLU TELAAH.
   - Lebih anggota => PERLU TELAAH; sistem tidak menebak pembagian dua pasangan/regu tanpa identitas tim terpisah.
4. Waza 1-6 harus terisi pada setiap anggota Embu dan konsisten antaranggota.
5. Surat Kesehatan tetap CEK FISIK dan tidak menggagalkan READY.
6. Persyaratan WAJIB yang sumber kolomnya tidak tersedia bersifat fail-closed: tidak otomatis READY.
7. display_errors dimatikan; detail kesalahan masuk error_log server.
8. Pemeriksaan path file lokal dibatasi ke area aplikasi/uploads; URL eksternal hanya dianggap tercatat dan perlu verifikasi.
9. Ekspor XLSX/CSV dilindungi dari spreadsheet formula injection sederhana.
10. Cache-Control no-store untuk halaman data peserta.

STATUS DATA
- Halaman ini READ-ONLY terhadap database.
- Tidak ada INSERT/UPDATE/DELETE/DDL.
- unlink() hanya dipakai untuk menghapus file XLSX TEMPORER hasil ekspor setelah dikirim ke browser.

CARA PASANG
1. Backup file checking_peserta.php lama.
2. Upload file checking_peserta.php dari folder patch ini ke folder aplikasi MassKenshi.
3. Overwrite file lama.
4. Tidak perlu import SQL.
5. Buka menu Checking Peserta dan lakukan hard refresh (Ctrl+F5).

CATATAN OPERASIONAL
Jika satu kontingen memiliki lebih dari satu pasangan/regu pada kelas Embu yang sama tetapi database belum punya identitas tim/pasangan terpisah, V83 sengaja memberi status PERLU TELAAH. Ini lebih aman daripada menebak anggota tim dan menghasilkan READY palsu.
