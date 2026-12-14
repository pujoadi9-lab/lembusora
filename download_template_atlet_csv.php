<?php
/**
 * download_template_atlet_csv.php
 * Generator Template CSV/TXT untuk Import Masal Data Atlet Shorinji Kempo
 */

// Pastikan session dimulai sebelum output apa pun
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Validasi hak akses admin
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    exit('Unauthorized Access');
}

// Bersihkan seluruh output buffer sebelumnya untuk mencegah korupsi file unduhan
if (ob_get_level()) {
    ob_end_clean();
}

// Header HTTP untuk memaksa browser mengunduh berkas CSV
header('Description: File Transfer');
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="Template_Import_Atlet_Shorinji_Kempo.csv"');
header('Expires: 0');
header('Cache-Control: must-revalidate');
header('Pragma: public');

// Buka output stream PHP
$output = fopen('php://output', 'w');

// Tambahkan UTF-8 BOM agar kompatibel dengan Microsoft Excel saat dibuka langsung
fwrite($output, "\xEF\xBB\xBF");

// Data baris template (Header dan Contoh Data)
$rows = [
    ['Nama Atlet', 'Kontingen', 'Kategori', 'Kyu'],
    ['LUTHFI HARITS RASYAD', 'KOTA MAGELANG', 'Randori Putra > 55kg - 60kg', 'Kyu 1'],
    ['KANDI FIRMAN SAID, S.KOM', 'KABUPATEN TEMANGGUNG', 'Randori Putra > 70kg', 'Kyu 2']
];

// Tulis menggunakan pemisah pipa (|) tanpa tanda kutip ganda pembungkus
foreach ($rows as $row) {
    fwrite($output, implode('|', $row) . "\r\n");
}

// Tutup stream dan hentikan eksekusi skrip
fclose($output);
exit;