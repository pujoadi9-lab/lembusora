MassKenshi V86 – Panel Wasit Role & Credential Safe Guard
Tanggal: 22 November 2026

TUJUAN
Memisahkan hak akses dan kredensial Wasit/Juri, Koordinator Wasit, Abritase, dan Admin tanpa mengubah mekanisme pertandingan W1-W5 yang sudah berjalan.

ISI PATCH
1. panel_wasit.php
2. koordinator_wasit_auth.php
3. pengaturan_akses_wasit.php   (BARU)
4. portal_akses.php              (sinkron keterangan akses)

PERUBAHAN UTAMA
- Admin: full access semua Court.
- Koordinator: dapat mengelola W1-W5 HANYA pada Court yang tersimpan di session.
- Abritase: READ ONLY semua Court. Semua POST perubahan ditolak server-side.
- Abritase tidak menjalankan ensure/promote assignment ketika hanya membuka panel.
- Password Koordinator tidak lagi memakai tatami1/court1/tatami-1 milik Wasit.
- Password Abritase tidak lagi hard-coded sebagai "abritase".
- Password Koordinator per Court dan Abritase disimpan sebagai password_hash() di pengaturan_sistem.
- Rotasi password menghasilkan credential version baru; session lama otomatis tidak berlaku.
- Password Wasit/Juri existing TIDAK DIUBAH. Wasit tetap dapat memakai mekanisme login existing.

DATA YANG TIDAK DIUBAH OLEH PATCH
- nilai yang sudah disahkan
- pemenang
- drawing/bagan
- jadwal/rundown
- roster Wasit Court
- master atlet/kontingen
- hasil/medali/klasemen

CATATAN OPERASIONAL
Aksi GANTI SEKARANG dan KELUARKAN PAKSA pada panel Koordinator tetap mempertahankan perilaku existing: nilai sementara slot Juri lama pada sudut aktif dapat dibersihkan agar Juri pengganti menilai dari keadaan bersih. Nilai yang sudah disahkan tidak disentuh.

CARA PASANG
1. BACKUP file lama:
   - panel_wasit.php
   - koordinator_wasit_auth.php
   - portal_akses.php
2. Copy 4 file patch ke folder utama MassKenshi dan overwrite file dengan nama yang sama.
3. Login sebagai Admin MassKenshi.
4. Buka langsung:
      pengaturan_akses_wasit.php
5. Atur minimal:
   - password Abritase
   - password Koordinator untuk setiap Court yang digunakan
6. Setelah disimpan, buka koordinator_wasit_auth.php dan uji login.

PENTING SETELAH UPGRADE
- Password lama Koordinator yang sama dengan Wasit (tatami1, tatami2, dst.) TIDAK LAGI berlaku untuk login Koordinator.
- Password hard-coded "abritase" TIDAK LAGI berlaku.
- Session Koordinator/Abritase versi lama akan diminta login ulang.
- Password Wasit/Juri tidak berubah.

UJI YANG DISARANKAN
A. Koordinator Court 1
   - login dengan password baru Court 1: harus berhasil
   - coba ubah URL ?court_id=2: tetap Court 1
   - Simpan W1-W5: boleh

B. Abritase
   - login password Abritase: bisa melihat semua Court
   - coba POST/Reset/Swap: harus ditolak server sebagai READ ONLY
   - tombol perubahan tidak ditampilkan/aktif

C. Wasit biasa
   - login melalui wasit_auth.php seperti biasa
   - password Court existing tetap berfungsi sesuai mekanisme Wasit
   - tidak otomatis mendapatkan hak Koordinator

D. Rotasi
   - login Koordinator Court 1 pada perangkat A
   - Admin rotasi password Court 1
   - refresh perangkat A: session lama harus tidak berlaku

DATABASE
Tidak ada CREATE TABLE, ALTER TABLE, DROP TABLE, atau installer SQL.
Patch memakai tabel pengaturan_sistem yang sudah ada.

CATATAN PORTAL
portal_akses.php ikut disinkronkan agar tidak lagi menyebut Koordinator sebagai read-only atau memakai password yang sama dengan Wasit.
