<?php
// MASSKENSHI V59 - Gateway Download Daftar Juara MC (READ ONLY)
// Seluruh perhitungan MC dilakukan di catatan_pertandingan.php agar tampilan web,
// laporan akhir, dan file MC menggunakan sumber hasil yang sama.
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login_admin.php');
    exit;
}
header('Location: catatan_pertandingan.php?download_juara_mc=1');
exit;
