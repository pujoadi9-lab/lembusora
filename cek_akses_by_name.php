<?php
// cek_akses_by_name.php
session_start();
require_once 'config.php';

if (!isset($_SESSION['kontingen_logged_in']) || $_SESSION['kontingen_logged_in'] !== true) {
    header("Location: index.php");
    exit;
}

$kontingen_id = $_SESSION['kontingen_id'];

try {
    // Cek apakah kontingen sudah pernah mengisi Tahap 1 (By Number)
    $stmt_cek = $pdo->prepare("SELECT COUNT(*) FROM pendaftaran_by_number WHERE kontingen_id = ?");
    $stmt_cek->execute([$kontingen_id]);
    $jumlah_by_number = $stmt_cek->fetchColumn();

    if ($jumlah_by_number == 0) {
        // Jika belum mengisi, set session notifikasi gagal dan kembalikan ke dashboard
        $_SESSION['notif_pesan'] = "Anda belum melakukan pendaftaran Tahap 1 (By Number). Harap hubungi panitia.";
        $_SESSION['notif_tipe'] = "gagal";
        header("Location: dashboard_kontingen.php");
        exit;
    } else {
        // Jika sudah, teruskan ke halaman pendaftaran by name yang sebenarnya
        header("Location: pendaftaran_by_name.php");
        exit;
    }
} catch (PDOException $e) {
    $_SESSION['notif_pesan'] = "Terjadi kesalahan sistem: " . $e->getMessage();
    $_SESSION['notif_tipe'] = "gagal";
    header("Location: dashboard_kontingen.php");
    exit;
}