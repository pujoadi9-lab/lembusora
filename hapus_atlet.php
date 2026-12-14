<?php
/**
 * hapus_atlet.php
 * Backend Controller untuk Menghapus Data Kenshi / Atlet Kontingen
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'config.php';

// Validasi Keamanan Sesi Kontingen
if (!isset($_SESSION['kontingen_logged_in']) || $_SESSION['kontingen_logged_in'] !== true) {
    header("Location: index.php");
    exit;
}

$kontingen_id = $_SESSION['kontingen_id'];
$atlet_id     = $_GET['id'] ?? null;

if ($atlet_id) {
    try {
        // Validasi kepemilikan atlet: Pastikan atlet benar-benar milik kontingen yang sedang login (Mencegah IDOR)
        $stmt_check = $pdo->prepare("SELECT id, nama_lengkap FROM atlet WHERE id = :id AND kontingen_id = :kid");
        $stmt_check->execute([':id' => $atlet_id, ':kid' => $kontingen_id]);
        $atlet = $stmt_check->fetch(PDO::FETCH_ASSOC);

        if ($atlet) {
            $pdo->beginTransaction();

            // 1. Hapus relasi pemetaan di tahap 2 (By Name) jika ada, untuk menghindari yatim piatu data (orphan records)
            $stmt_map = $pdo->prepare("DELETE FROM pemetaan_by_name WHERE atlet_id = :id");
            $stmt_map->execute([':id' => $atlet_id]);

            // 2. Hapus data utama atlet
            $stmt_del = $pdo->prepare("DELETE FROM atlet WHERE id = :id AND kontingen_id = :kid");
            $stmt_del->execute([':id' => $atlet_id, ':kid' => $kontingen_id]);

            $pdo->commit();

            $_SESSION['notif_pesan'] = "Kenshi " . htmlspecialchars($atlet['nama_lengkap']) . " berhasil dihapus dari database.";
            $_SESSION['notif_tipe']  = "sukses";
        } else {
            $_SESSION['notif_pesan'] = "Data kenshi tidak ditemukan atau Anda tidak memiliki hak akses untuk menghapusnya.";
            $_SESSION['notif_tipe']  = "gagal";
        }
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['notif_pesan'] = "Gagal menghapus data atlet: " . $e->getMessage();
        $_SESSION['notif_tipe']  = "gagal";
    }
} else {
    $_SESSION['notif_pesan'] = "ID atlet tidak valid.";
    $_SESSION['notif_tipe']  = "gagal";
}

// Alihkan kembali ke halaman database atlet
header("Location: database_atlet.php");
exit;