MassKenshi - Manajemen Kontingen V73 Security Hardening
Tanggal paket: 22 November 2026

ISI PATCH
1. manajemen_kontingen.php
2. proses_impersonate.php
3. proses_upload_logo.php

PERBAIKAN UTAMA
- PANEL/impersonation diubah dari GET menjadi POST + CSRF.
- Session ID diregenerasi saat Admin masuk sebagai Kontingen.
- Pesan exception database mentah tidak lagi ditampilkan.
- Upload logo wajib memiliki session sah.
- Admin upload logo wajib CSRF.
- Kontingen hanya boleh mengganti logo miliknya sendiri; kontingen_id dari POST diabaikan untuk user Kontingen.
- Validasi file memakai MIME asli; ekstensi output ditentukan dari MIME, bukan nama file upload.
- Nama file logo dibuat acak.
- Logo lama baru dihapus setelah database berhasil menyimpan logo baru.
- manajemen_kontingen.php tidak menjalankan runtime CREATE TABLE.
- Toast menggunakan textContent, bukan innerHTML.
- CSV Nama Kontingen & PIN diberi perlindungan formula injection.

KOMPATIBILITAS
- Tidak ada SQL yang perlu di-import.
- Tidak mengubah skor, hasil pertandingan, bagan, medali, jadwal, atau pengesahan.
- Upload logo dari halaman Kontingen lama tetap didukung; ID Kontingen selalu dikunci dari session.

CARA PASANG
1. Backup 3 file lama.
2. Copy 3 file dari ZIP ini ke folder aplikasi MassKenshi dan timpa file lama.
3. Login Admin, buka Manajemen Kontingen.
4. Uji Upload Logo pada satu Kontingen.
5. Klik PANEL pada satu Kontingen dan pastikan masuk dashboard Kontingen.
6. Logout/keluar impersonation seperti alur existing.

CATATAN
File manajer_official harus sudah tersedia pada database. Versi sebelumnya membuat tabel tersebut otomatis saat halaman dibuka; V73 hanya memeriksa keberadaannya agar halaman operasional tidak menjalankan DDL.
