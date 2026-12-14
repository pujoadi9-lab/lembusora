# Perbaikan Sinkronisasi Input Penilaian ↔ Layar TV

Versi ini menyamakan sumber nilai antara `input_penilaian.php` dan `layar_tv.php`.

## Rumus Embu
- Nilai setiap juri = **Komposisi + Teknik**.
- 5 juri: nilai tertinggi dan terendah di-DROP; 3 nilai tengah dijumlahkan.
- 3 juri: ketiga nilai dijumlahkan.
- Denda dikurangkan setelah nilai murni diperoleh.
- Nilai akhir tidak dihitung ulang oleh TV. TV menerima snapshot dari halaman input.

## Sinkronisasi
- `input_penilaian.php` menyimpan snapshot juri ke `session_matras`.
- `api_session_matras.php` mengembalikan snapshot tersebut ke TV.
- `layar_tv.php` polling setiap 1 detik sebagai fallback Pusher.
- Snapshot menyimpan `komposisi`, `teknik`, `total`, dan status `dianulir`.

## Kompatibilitas
Data lama yang belum mempunyai `komposisi` tetap dibaca dengan fallback dari field `total`.
