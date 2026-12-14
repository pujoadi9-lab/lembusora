<?php
/**
 * proses_manajemen_pendaftaran.php
 * Backend Controller Status Pendaftaran
 * V76 - tambah kontrol pendaftaran kontingen baru + hardening CSRF.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'config.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login_admin.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: manajemen_pendaftaran.php");
    exit;
}

try {
    $token_sistem = (string)($_SESSION['csrf_token'] ?? '');
    $token_input  = (string)($_POST['csrf_token'] ?? '');

    if ($token_sistem === '' || $token_input === '' || !hash_equals($token_sistem, $token_input)) {
        throw new RuntimeException("Token keamanan tidak valid atau kedaluwarsa.");
    }

    $data_update = [
        'kontingen_baru' => isset($_POST['kontingen_baru']) ? 1 : 0,
        'database_atlet' => isset($_POST['database_atlet']) ? 1 : 0,
        'by_number'      => isset($_POST['by_number']) ? 1 : 0,
        'by_name'        => isset($_POST['by_name']) ? 1 : 0,
    ];

    $stmt = $pdo->prepare("
        INSERT INTO pengaturan_pendaftaran (tahap_key, status_buka)
        VALUES (:key, :status)
        ON DUPLICATE KEY UPDATE status_buka = :status_update
    ");

    $pdo->beginTransaction();
    foreach ($data_update as $key => $status) {
        $stmt->execute([
            ':key'           => $key,
            ':status'        => $status,
            ':status_update' => $status,
        ]);
    }
    $pdo->commit();

    $_SESSION['notif_pesan'] = "Status tahapan pendaftaran berhasil diperbarui.";
    $_SESSION['notif_tipe']  = "sukses";
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[MASSKENSHI PENDAFTARAN] ' . $e->getMessage());
    $_SESSION['notif_pesan'] = "Gagal memperbarui status pendaftaran. Silakan coba kembali.";
    $_SESSION['notif_tipe']  = "gagal";
}

header("Location: manajemen_pendaftaran.php");
exit;
