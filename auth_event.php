<?php
/*
 * MASSKENSHI V5.02B - B1.2
 * AUTH EVENT GUARD
 *
 * Khusus modul multi-kejuaraan.
 * Tidak mengubah tabel atau data lama.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_name('MK_EVENT_PORTAL');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/masskenshi/',
        'secure' => !empty($_SERVER['HTTPS'])
            && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

require_once __DIR__ . '/config.php';

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

$mkEventUser = null;
$mkEventId = 0;

if (
    empty($_SESSION['mke_user_id']) ||
    empty($_SESSION['mke_auth_tag'])
) {
    header(
        'Location: manajemen_admin_event.php?portal=1'
    );
    exit;
}

try {
    if (!isset($pdo) || !($pdo instanceof PDO)) {
        throw new RuntimeException(
            'Koneksi database tidak tersedia.'
        );
    }

    $stmt = $pdo->prepare("
        SELECT
            u.id,
            u.event_id,
            u.username,
            u.nama_lengkap,
            u.role,
            u.is_active,
            u.password_hash,
            e.nama AS event_name,
            e.kode AS event_code,
            e.status AS event_status
        FROM mk_event_users u
        INNER JOIN mk_events e
            ON e.id = u.event_id
        WHERE u.id = ?
        LIMIT 1
    ");

    $stmt->execute([
        (int)$_SESSION['mke_user_id']
    ]);

    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    $allowedRoles = [
        'admin_event',
        'panitia_registrasi',
        'panitia_pertandingan'
    ];

    $valid = $user
        && (int)$user['is_active'] === 1
        && (int)$user['event_id'] > 0
        && $user['event_status'] !== 'arsip'
        && in_array(
            $user['role'],
            $allowedRoles,
            true
        )
        && hash_equals(
            hash(
                'sha256',
                (string)$user['password_hash']
            ),
            (string)$_SESSION['mke_auth_tag']
        );

    if (!$valid) {
        unset(
            $_SESSION['mke_user_id'],
            $_SESSION['mke_auth_tag']
        );

        http_response_code(403);
        exit('Sesi Admin Event tidak valid. Silakan login kembali.');
    }

    $mkEventUser = $user;
    $mkEventId = (int)$user['event_id'];

} catch (Throwable $e) {
    error_log(
        '[MassKenshi B1.2] Gagal memeriksa autentikasi event.'
    );

    http_response_code(503);
    exit('Pemeriksaan akses kejuaraan tidak tersedia.');
}
