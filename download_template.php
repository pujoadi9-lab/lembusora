<?php
// download_template.php
session_start();

// 1. Validasi Keamanan: Pastikan hanya kontingen yang login yang bisa mendownload
if (!isset($_SESSION['kontingen_logged_in']) || $_SESSION['kontingen_logged_in'] !== true) {
    header("Location: index.php");
    exit;
}

// 2. Tentukan Nama File yang akan didownload
$filename = "Template_Atlet_Shorinji_Kempo_" . date('Ymd') . ".csv";

// 3. Atur HTTP Header agar browser memicu proses Download File
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

// 4. Buka output stream (langsung di-output ke browser)
$output = fopen('php://output', 'w');

// Tambahkan BOM (Byte Order Mark) UTF-8 agar teks/karakter khusus terbaca sempurna di Excel
fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

// 5. INSTRUKSI KOLOM EXCEL (sep=;)
// Baris ini memberi tahu Microsoft Excel agar otomatis memecah data berdasarkan tanda titik koma (;)
fwrite($output, "sep=;\r\n");

// 6. Definisikan Header Kolom (Baris Pertama) menggunakan delimiter titik koma (;)
$headers = [
    'Nama Lengkap',
    'Jenis Kelamin (L/P)',
    'Tempat Lahir',
    'Tanggal Lahir (YYYY-MM-DD)',
    'Tingkatan (Misal: Kyu 3, Dan 1)',
    'Berat Badan (Kg)',
    'Tinggi Badan (Cm)',
    'Asal Dojo (Opsional)'
];

fputcsv($output, $headers, ';');

// 7. Definisikan Contoh Data (Baris Panduan untuk Kontingen)
$sample_data_1 = [
    'Budi Santoso',
    'L',
    'Jakarta',
    '2005-08-17',
    'Kyu 3',
    '60.5',
    '170',
    'Dojo Universitas Diponegoro'
];

$sample_data_2 = [
    'Siti Aminah',
    'P',
    'Semarang',
    '2006-02-20',
    'Kyu 4',
    '50.0',
    '160',
    'Dojo PLN'
];

// Tulis contoh data ke file CSV dengan delimiter titik koma (;)
fputcsv($output, $sample_data_1, ';');
fputcsv($output, $sample_data_2, ';');

// 8. Tutup stream
fclose($output);
exit;
?>