MASSKENSHI V85 - ELIGIBILITY INTEGRATION SAFE GUARD
====================================================

TUJUAN
------
Menyatukan pengaturan Eligibility dengan Database Atlet, By Name, dan Finalisasi.
Patch ini TIDAK mengubah hasil pertandingan, drawing, jadwal aktual, skor, pengesahan, podium, atau medali.

FILE PATCH
----------
1. eligibility_engine.php

CARA PASANG
-----------
1. BACKUP file eligibility_engine.php yang sekarang.
2. Copy file eligibility_engine.php dari paket V85 ke folder utama MassKenshi.
3. Timpa eligibility_engine.php lama.
4. TIDAK perlu import SQL.
5. TIDAK perlu installer.

YANG DIPERBAIKI V85
-------------------
- Tanggal acuan mode TANGGAL_KEJUARAAN sekarang membaca tanggal_kejuaraan dari konfigurasi.
- Fungsi mkEligibilityResolveKelasByKategori() tersedia untuk By Name.
- Fungsi mkEligibilityDataReadiness() tersedia untuk Database Atlet.
- Usia min/maks benar-benar diperiksa.
- Naik kategori / turun kategori diperiksa.
- Jenjang pendidikan diperiksa.
- Kelas sekolah min/maks diperiksa.
- Wajib verifikasi EDU diperiksa.
- Gender PUTRA/PUTRI diperiksa per atlet.
- Gender CAMPURAN diperiksa pada komposisi pasangan/regu.
- Tingkatan minimum/maksimum Kyu/Dan diperiksa.
- Minimal 1 anggota usia utama pada pasangan/regu dihitung dari relasi usia, bukan label status akhir.
- PERLU_VERIFIKASI boleh disimpan tetapi akan menahan Finalisasi melalui pendaftaran_rules.php existing.
- TIDAK_MEMENUHI memblokir simpan By Name melalui proses_by_name_single.php existing.
- Mapping kategori ke master_kelas dibuat konservatif; mapping ambigu tidak diloloskan diam-diam.

CATATAN RANDORI WAJIB EMBU
--------------------------
Aturan "Atlet Randori wajib mengikuti minimal 1 nomor Embu" tetap menggunakan
pengaturan pertandingan + pendaftaran_rules.php existing. V85 tidak mengubah aturan itu.
Finalisasi tetap menolak atlet Randori yang belum memiliki minimal 1 nomor Embu bila rule aktif.

KETENTUAN DATA TINGKATAN
------------------------
Format yang dikenali antara lain:
- Kyu 3 / 3 Kyu
- Dan 1 / 1 Dan
- Shodan, Nidan, Sandan, Yondan, Godan, Rokudan

Urutan kemampuan diperlakukan:
Kyu besar -> Kyu kecil -> Dan 1 -> Dan 2 -> dst.
Contoh: Kyu 3 < Kyu 2 < Kyu 1 < Dan 1 < Dan 2.

STATUS
------
SESUAI            : memenuhi rule.
NAIK_KATEGORI     : usia di bawah kelompok utama tetapi naik kategori diizinkan.
PERLU_VERIFIKASI  : data belum lengkap / kondisi perlu verifikasi; boleh disimpan, finalisasi tertahan.
TIDAK_MEMENUHI    : melanggar rule; tidak boleh disimpan pada By Name.

UJI YANG DISARANKAN SETELAH COPY
--------------------------------
1. Admin -> Pengaturan Eligibility -> Engine ON.
2. Pilih Acuan Usia = Tanggal Kejuaraan dan isi tanggal.
3. Atur 1 kelas dengan USIA_EDU, usia min/maks, jenjang, kelas sekolah, gender, tingkatan.
4. Login Kontingen -> Database Atlet. Pastikan status Kesiapan Eligibility tampil.
5. By Name:
   - atlet sesuai harus dapat dipilih;
   - atlet TIDAK_MEMENUHI harus diblokir;
   - atlet PERLU_VERIFIKASI boleh disimpan dengan warning.
6. Finalisasi:
   - PERLU_VERIFIKASI harus menahan finalisasi;
   - Randori wajib Embu tetap menahan finalisasi bila atlet Randori belum ikut Embu.

SAFE GUARD
----------
- Tidak ada CREATE TABLE / ALTER TABLE / DROP TABLE.
- Tidak ada DELETE/UPDATE terhadap skor, hasil, drawing, jadwal, pengesahan, podium.
- Engine bersifat read-only terhadap konfigurasi dan data atlet.
