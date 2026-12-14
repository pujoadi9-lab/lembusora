# V4 - Sinkronisasi Input Penilaian dan Layar TV

Perbaikan utama:
- Mencegah tab input lama menimpa sesi TV yang sedang aktif menggunakan `session_nonce`.
- `session_type` membedakan Embu dan Randori secara eksplisit.
- Saat peserta/partai baru dipanggil, sesi TV disimpan terlebih dahulu sebelum event Pusher dikirim.
- Randori sekarang juga disimpan ke `session_matras`, sehingga TV tidak lagi mengambil peserta Embu lama.
- TV menggunakan `cache: no-store` dan timestamp pada polling.
- Polling nilai Embu dari tab lama dihentikan ketika tab tidak terlihat.
- Nilai Embu tetap menggunakan snapshot nilai Juri yang sama antara input dan TV.

## Instalasi
1. Salin isi ZIP ke folder aplikasi dan timpa file lama.
2. Pastikan PHP dapat melakukan ALTER TABLE pada database, atau jalankan `upgrade_v4_tv_sync.sql` sekali melalui phpMyAdmin.
3. Tutup tab `input_penilaian.php` lama yang masih terbuka.
4. Buka kembali input penilaian, pilih Court dan partai/peserta.
5. Tekan **DIPANGGIL**. TV harus berpindah ke peserta tersebut.
6. Untuk memastikan tidak ada cache browser, hard refresh halaman TV dengan Ctrl+F5.
