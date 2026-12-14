# Patch UI V5.1 - Panggil ke Matras + Layar TV

## File
- `input_penilaian.php`
- `layar_tv.php`

## Fitur
1. Tombol **PANGGIL KE MATRAS** pada `input_penilaian.php` mengirim data partai/peserta aktif ke `api_session_matras.php` melalui POST JSON.
2. `dashboard_wasit.php` yang sudah ada melakukan polling `api_session_matras.php` setiap 3 detik, sehingga data panggilan otomatis muncul pada dashboard wasit untuk court yang sama. Pusher tetap dapat bekerja jika terkonfigurasi.
3. Toggle **Tampilkan Layar TV** membuka `layar_tv.php?court_id=N` di tab baru.
4. Saat toggle OFF, tab TV yang dibuka oleh tombol ditutup.

## Instalasi
Replace dua file di aplikasi MassKenshi dengan file patch ini. Tidak perlu perubahan database untuk fitur ini karena menggunakan tabel `session_matras` yang sudah disediakan oleh `api_session_matras.php`.

## Catatan
- Browser harus mengizinkan pop-up dari halaman `input_penilaian.php` agar tab TV dapat dibuka.
- `peserta_id` yang dikirim adalah ID `hasil_drawing`, konsisten dengan penggunaan `api_session_matras.php` dan dashboard TV/wasit pada aplikasi saat ini.
