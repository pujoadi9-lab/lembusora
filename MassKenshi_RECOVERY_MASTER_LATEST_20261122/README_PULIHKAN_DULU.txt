MASSKENSHI - RECOVERY MASTER LATEST 22 NOVEMBER 2026
===================================================

TUJUAN
------
Paket ini dibuat setelah source MassKenshi tidak sengaja tertimpa hasil extract backup lama.
Paket berisi OVERLAY file terbaru yang dapat dipulihkan dari artefak patch dan file Project
hingga kondisi kerja terakhir sebelum insiden (termasuk V86).

LANGKAH PEMULIHAN AMAN
----------------------
1. JANGAN IMPORT SQL / DATABASE BACKUP LAMA.
2. Buat backup BARU dari folder MassKenshi yang sekarang (meskipun kondisinya sudah terlanjur lama).
3. Buka folder: UPLOAD_TO_MASSKENSHI_ROOT
4. Upload SEMUA ISINYA ke root aplikasi MassKenshi dan pilih OVERWRITE/REPLACE file dengan nama sama.
5. Jangan menghapus folder uploads/ dan jangan mengganti config.php.
6. Hard refresh browser (Ctrl+F5), lalu login Admin.

SETELAH UPLOAD, CEK URUTAN INI
------------------------------
- Dashboard Admin
- Pengaturan Eligibility / Pengaturan Pertandingan
- Database Atlet -> By Name -> Finalisasi
- Checking Peserta
- Penimbangan Randori
- Drawing / Jadwal / Penilaian (uji dengan data ujicoba dahulu)
- Portal Wasit / Panel Wasit
- Rekap Hasil / Portal Official

V86 - AKSES WASIT
-----------------
Login Admin lalu buka pengaturan_akses_wasit.php.
Pastikan password Abritase dan password Koordinator tiap Court sudah terset.
Password Wasit tatami1/tatami2/... tetap khusus Wasit; bukan lagi password Koordinator.

PENTING TENTANG DATABASE
------------------------
Paket ini TIDAK membawa dump SQL dan TIDAK melakukan rollback database.
Jika insiden hanya berupa extract ZIP source lama, data MySQL yang sekarang kemungkinan masih tetap terbaru.
Jika ternyata tadi juga sempat IMPORT SQL backup lama di phpMyAdmin, JANGAN lanjutkan transaksi/input baru;
recovery database harus dilakukan terpisah dari backup hosting / binlog / snapshot database.

BATAS RECOVERY YANG DIKETAHUI
-----------------------------
Kami berhasil memulihkan file patch terbaru V59/Official/Rekap dan V73-V86, serta file integrasi
Eligibility/By Name/Finalisasi dan ekosistem Wasit yang tersedia persis di Project.

Dua file dependensi tidak tersedia sebagai artefak final yang dapat diekspor ulang pada sesi recovery ini:
- wasit_panel_lib.php
- proses_education_profile_kontingen.php

Paket ini sengaja TIDAK menebak/mengarang kedua file tersebut. Biarkan versi yang saat ini ada di server.
Jika setelah overlay fitur Panel Wasit atau simpan Profil Pendidikan error, unggah kedua file dari server
atau ZIP folder MassKenshi setelah recovery agar dapat direkonsiliasi dengan versi akhir secara aman.

Installer V77
-------------
install_pengaturan_pertandingan_v77.php ikut dipulihkan karena merupakan bagian patch V77.
JANGAN jalankan installer jika struktur tabel pengaturan sudah ada dan normal.

File MANIFEST_SHA256.txt berisi checksum seluruh file overlay untuk verifikasi integritas.

FILE INTI YANG DIKETAHUI PUNYA VERSI PROJECT LEBIH BARU, TETAPI TIDAK DAPAT DIEKSPOR ULANG OTOMATIS
---------------------------------------------------------------------------------------------------
Project masih mengindeks versi akhir file di bawah, tetapi byte mentahnya tidak tersedia untuk dimasukkan
ke ZIP recovery otomatis pada sesi ini. Karena itu paket Recovery Master TIDAK meng-overwrite file-file ini:
- drawing_bagan.php (Project: drawing_bagan (13).php)
- manajemen_jadwal.php (Project: manajemen_jadwal (13).php)
- input_penilaian.php (Project: input_penilaian (22).php)
- manajemen_cetak_form.php (Project: manajemen_cetak_form(3).php)
- get_atlet_drawing.php (Project: get_atlet_drawing (2).php)
- layar_tv.php (Project memiliki beberapa revisi lanjutan; perlu rekonsiliasi dari ZIP live)

Jadi: paket ini adalah recovery AMAN dan besar untuk perubahan yang artefaknya dapat diverifikasi, tetapi belum
boleh disebut clone 100% byte-for-byte dari source akhir. Setelah overlay ini dipasang, kirim ZIP folder aplikasi
yang sekarang agar file di atas dapat dibandingkan dan dipulihkan pada Recovery Pass 2 tanpa menyentuh database.
