# Sistem Pertandingan Kempo V4

V4 menambahkan Match Control profesional, timer pertandingan, bracket Randori, perebutan Juara 3, podium 1-3, assignment court, dan live display per court.

## Instalasi
1. Backup database `kejuaraan_kempo`.
2. Import `upgrade_v4.sql` setelah upgrade_v3.sql.
3. Buka `match_control_v4.php` untuk kontrol panitia.
4. Buka `bracket_v4.php` untuk bagan.
5. Buka `podium_v4.php` untuk hasil juara.
6. Buka `live_court_v4.php?court_id=1` pada TV Court 1.

Timer default 3 menit. Timer dapat start/pause/reset dan tersimpan di database.
