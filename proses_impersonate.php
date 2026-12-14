<?php
// proses_impersonate.php - Security Hardening V73
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config.php';

// Hanya Admin yang boleh melakukan impersonasi Kontingen.
if (empty($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login_admin.php');
    exit;
}

// Impersonasi mengubah konteks sesi, sehingga wajib POST + CSRF.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    $_SESSION['notif_pesan'] = 'Metode akses PANEL tidak valid. Silakan masuk melalui Manajemen Kontingen.';
    $_SESSION['notif_tipe'] = 'gagal';
    header('Location: manajemen_kontingen.php');
    exit;
}

$sessionToken = (string)($_SESSION['csrf_token'] ?? '');
$inputToken   = (string)($_POST['csrf_token'] ?? '');
if ($sessionToken === '' || $inputToken === '' || !hash_equals($sessionToken, $inputToken)) {
    http_response_code(403);
    $_SESSION['notif_pesan'] = 'Token keamanan tidak valid. Muat ulang Manajemen Kontingen lalu coba lagi.';
    $_SESSION['notif_tipe'] = 'gagal';
    header('Location: manajemen_kontingen.php');
    exit;
}

$idKontingen = max(0, (int)($_POST['kontingen_id'] ?? 0));
if ($idKontingen <= 0) {
    $_SESSION['notif_pesan'] = 'Kontingen yang dipilih tidak valid.';
    $_SESSION['notif_tipe'] = 'gagal';
    header('Location: manajemen_kontingen.php');
    exit;
}

try {
    $stmt = $pdo->prepare('SELECT id, nama_kontingen FROM kontingen WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $idKontingen]);
    $kontingen = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$kontingen) {
        throw new RuntimeException('Kontingen tidak ditemukan.');
    }

    // Regenerasi ID sesi tanpa menghilangkan session Admin.
    session_regenerate_id(true);

    $_SESSION['kontingen_logged_in'] = true;
    $_SESSION['kontingen_id']        = (int)$kontingen['id'];
    $_SESSION['nama_kontingen']      = (string)$kontingen['nama_kontingen'];
    $_SESSION['is_impersonating']    = true;

    header('Location: dashboard_kontingen.php');
    exit;
} catch (Throwable $e) {
    // Jangan tampilkan pesan database mentah ke browser.
    $_SESSION['notif_pesan'] = 'Gagal mengakses panel kontingen tersebut.';
    $_SESSION['notif_tipe'] = 'gagal';
    header('Location: manajemen_kontingen.php');
    exit;
}
