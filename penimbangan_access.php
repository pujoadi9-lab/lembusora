<?php
// penimbangan_access.php - MASS KENSHI Portal Akses V81 Safe Guard
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once __DIR__ . '/config.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

function patGetToken(PDO $pdo): string {
    try {
        $st = $pdo->prepare("SELECT setting_value FROM pengaturan_sistem WHERE setting_key='penimbangan_access_token' LIMIT 1");
        $st->execute();
        $v = $st->fetchColumn();
        $token = $v === false ? '' : trim((string)$v);
        return preg_match('/^[a-f0-9]{64}$/', $token) === 1 ? $token : '';
    } catch (Throwable $e) {
        error_log('Penimbangan Access V81: ' . $e->getMessage());
        return '';
    }
}

if (isset($_GET['logout'])) {
    unset(
        $_SESSION['petugas_timbang_logged_in'],
        $_SESSION['petugas_timbang_login_at'],
        $_SESSION['petugas_timbang_csrf'],
        $_SESSION['petugas_timbang_token_hash'],
        $_SESSION['notif_pesan'],
        $_SESSION['notif_tipe']
    );
    if (session_status() === PHP_SESSION_ACTIVE) { session_regenerate_id(true); }
    header('Location: penimbangan_access.php?keluar=1');
    exit;
}

$storedToken = patGetToken($pdo);
$token = trim((string)($_GET['k'] ?? ''));
$valid = false;
if ($storedToken !== '' && $token !== '' && strlen($token) <= 256) {
    $valid = hash_equals(hash('sha256', $storedToken), hash('sha256', $token));
}

if ($valid) {
    session_regenerate_id(true);
    $_SESSION['petugas_timbang_logged_in'] = true;
    $_SESSION['petugas_timbang_login_at'] = time();
    $_SESSION['petugas_timbang_csrf'] = bin2hex(random_bytes(32));
    $_SESSION['petugas_timbang_token_hash'] = hash('sha256', $storedToken);
    header('Location: penimbangan_petugas.php');
    exit;
}

http_response_code(403);
?>
<!DOCTYPE html>
<html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><title>Akses Penimbangan - MASS KENSHI</title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="min-h-screen bg-slate-950 text-slate-100 flex items-center justify-center p-4">
<div class="w-full max-w-md rounded-3xl border border-slate-800 bg-slate-900 p-7 shadow-2xl text-center">
    <div class="text-4xl mb-4">⚖️</div>
    <div class="text-[10px] font-black tracking-[.2em] uppercase text-red-400">MASS KENSHI</div>
    <h1 class="mt-2 text-xl font-black text-white">Portal Petugas Penimbangan</h1>
    <?php if (isset($_GET['keluar'])): ?>
        <p class="mt-4 text-sm text-emerald-300">Sesi petugas sudah ditutup.</p>
        <p class="mt-2 text-xs text-slate-400">Untuk masuk kembali, gunakan link akses khusus terbaru yang diberikan panitia.</p>
    <?php elseif ($storedToken === ''): ?>
        <p class="mt-4 text-sm text-amber-300">Link Penimbangan belum diaktifkan Administrator.</p>
        <p class="mt-2 text-xs text-slate-400">Administrator perlu membuka Portal Akses lalu menekan Buat Link Penimbangan.</p>
    <?php else: ?>
        <p class="mt-4 text-sm text-red-300">Link akses tidak valid, sudah dirotasi, atau tidak lengkap.</p>
        <p class="mt-2 text-xs text-slate-400">Gunakan link khusus Penimbangan terbaru yang diberikan Administrator.</p>
    <?php endif; ?>
</div>
</body></html>
