<?php
// Logout hanya untuk sesi khusus Petugas Timbang; tidak mengganggu sesi Admin utama.
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
session_name('MASSKENSHI_TIMBANG');
session_start();
$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params['path'] ?? '/', $params['domain'] ?? '',
        (bool)($params['secure'] ?? false), (bool)($params['httponly'] ?? true)
    );
}
session_destroy();
header('Location: petugas_timbang_auth.php');
exit;
