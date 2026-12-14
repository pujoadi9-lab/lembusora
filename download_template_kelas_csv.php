<?php
/**
 * download_template_kelas_csv.php
 * Generator Template CSV Master Kelas & Sistem Pertandingan Shorinji Kempo
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'config.php';

// Validasi Keamanan Sesi Admin
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login_admin.php");
    exit;
}

// Bersihkan seluruh output buffer sebelumnya agar file CSV tidak terdistorsi
while (ob_get_level()) {
    ob_end_clean();
}

// Header HTTP lengkap untuk memaksa browser mengunduh file CSV
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="Template_Master_Kelas_Shorinji_Kempo.csv"');
header('Cache-Control: max-age=0, no-cache, must-revalidate, proxy-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

$output = fopen('php://output', 'w');

// Tambahkan UTF-8 BOM untuk kompatibilitas penuh dengan Microsoft Excel
fwrite($output, "\xEF\xBB\xBF");

// Data baris template (Header & Contoh Data)
$rows = [
    ['Nama Kategori Kelas', 'Jenis Lomba', 'Kelompok Tanding', 'Sistem Pertandingan', 'Max Peserta Pool'],
    ['RANDORI PUTRA > 55KG - 60KG', 'Randori', 'RANDORI PUTRA', 'Sistem Gugur (Single Elimination)', '8'],
    ['RANDORI PUTRI > 50KG - 55KG', 'Randori', 'RANDORI PUTRI', 'Sistem Gugur (Single Elimination)', '8'],
    ['EMBU BERPASANGAN PUTRA KYUKENSHI', 'Embu', 'EMBU BERPASANGAN', 'Babak Penyisihan (Pool)', '6'],
    ['EMBU BEREGU PUTRI', 'Embu', 'EMBU BEREGU PUTRI', 'Babak Penyisihan (Pool)', '6']
];

foreach ($rows as $row) {
    fwrite($output, implode('|', $row) . "\r\n");
}

fclose($output);
exit;