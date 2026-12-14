<?php
// download_template_csv.php
session_start();
require_once 'config.php';

// Validasi admin
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login_admin.php");
    exit;
}

// Set header agar file langsung diunduh sebagai CSV
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=Template_Import_Kontingen.csv');

// Buka output stream
$output = fopen('php://output', 'w');

// Tulis baris header (Baris ke-1)
fputcsv($output, ['Nama Kontingen', 'PIN Akses (Kosongkan untuk Auto-Generate)']);

// Tulis beberapa contoh data (Baris ke-2 dan ke-3)
fputcsv($output, ['Dojo Undip Semarang', 'UNDIP2026']);
fputcsv($output, ['Dojo Pemprov Jateng', '']);

fclose($output);
exit;
?>