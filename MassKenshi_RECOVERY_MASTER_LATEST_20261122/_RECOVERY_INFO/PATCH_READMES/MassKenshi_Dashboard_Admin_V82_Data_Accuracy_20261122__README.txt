MASSKENSHI DASHBOARD ADMIN V82 - DATA ACCURACY SAFE GUARD
Tanggal: 22 November 2026

ISI PATCH
- dashboard_admin.php

PERUBAHAN V82
1. Total Kelas Pertandingan Aktif hanya menghitung master_kelas.status_aktif = 1.
2. Rekap peserta per kelas memakai pemetaan_by_name.kelas_id sebagai sumber utama.
3. Data legacy tetap didukung: fallback nama kategori hanya jika kelas_id NULL/0.
4. Jumlah atlet memakai COUNT(DISTINCT pbn.atlet_id) agar tidak ganda.
5. Status kelas pada tabel mengikuti status_aktif: Dibuka / Ditutup.
6. Indikator ONLINE/GANGGUAN mengikuti keberhasilan query utama dashboard.
7. Detail error database hanya dicatat ke error_log server.

KEAMANAN / INTEGRITAS
- Patch tetap read-only.
- Tidak ada INSERT, UPDATE, DELETE, CREATE TABLE, ALTER TABLE, DROP, TRUNCATE.
- Tidak mengubah drawing, nilai, hasil, rundown, jadwal, medali, klasemen,
  pengesahan, atlet, kontingen, atau master_kelas.
- Tidak membutuhkan import SQL.

CARA PASANG
1. Backup dashboard_admin.php yang sedang aktif.
2. Copy dashboard_admin.php dari folder patch ini ke folder utama MassKenshi.
3. Login Admin lalu buka Dashboard Admin.
4. Periksa:
   - jumlah kelas aktif,
   - rincian peserta per kelas,
   - badge Dibuka/Ditutup,
   - indikator status sistem.

ROLLBACK
Kembalikan dashboard_admin.php hasil backup sebelumnya.
